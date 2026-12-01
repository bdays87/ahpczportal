<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banktransaction;
use App\Models\Customerprofession;
use App\Models\Invoice;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Portal side of the Sage connector contract.
 *
 * The connector (on the LAN next to Sage Evolution) polls these endpoints, pushes
 * the data to the Chips Sage Integration API and reports back.
 *
 * Sage customer code = the profession's registration number
 * (customerprofessions.registrationnumber). Sync status is tracked per customer
 * profession, so a practitioner with two professions is two Sage customers.
 */
class SageConnectorController extends Controller
{
    /**
     * Find the customer profession a Sage customer code refers to. The code is the
     * registration number; sage_customer_code is checked first because it is what
     * Sage acknowledged.
     */
    private function findProfessionByCode(string $code): ?Customerprofession
    {
        return Customerprofession::where('sage_customer_code', $code)->first()
            ?? Customerprofession::where('registrationnumber', $code)->first();
    }

    /**
     * Records still to send: never tried, pending, or failed more than 30 minutes ago.
     * A failed record is not retried every minute, so a few bad ones cannot flood the log or the queue.
     */
    private function pendingOrRetryable($query)
    {
        $query->whereNull('sage_sync_status')
            ->orWhere('sage_sync_status', 'PENDING')
            ->orWhere(function ($failed) {
                $failed->where('sage_sync_status', 'FAILED')
                    ->where(function ($t) {
                        $t->whereNull('sage_synced_at')->orWhere('sage_synced_at', '<=', now()->subMinutes(30));
                    });
            });
    }

    /** Queued by staff on the Sage Sync page first, then new records, then earlier failures. */
    private const QUEUE_ORDER = "CASE WHEN sage_sync_status = 'PENDING' THEN 0 WHEN sage_sync_status = 'FAILED' THEN 2 ELSE 1 END";

    /**
     * Optional ?codes=A,B restricts a sync to specific customer codes (registration numbers).
     * Used to test the integration with one or two practitioners before opening it up.
     */
    private function codes(Request $request): ?array
    {
        $codes = array_values(array_filter(array_map('trim', explode(',', (string) $request->input('codes', '')))));

        return $codes ?: null;
    }

    /**
     * GET /api/connector/customers/pending
     *
     * Customer professions awaiting sync to Sage. Query: since (datetime, default 7 days
     * ago), limit. Only APPROVED professions that have an APPROVED registration and
     * application, a registration number, and are not yet synced (or failed before).
     */
    public function getPendingCustomers(Request $request)
    {
        try {
            $sinceDate = Carbon::parse($request->input('since', Carbon::now()->subDays(7)->toIso8601String()));
            $limit = min(max((int) $request->input('limit', 100), 1), 500);

            $customers = Customerprofession::query()
                ->with('customer')
                ->where('status', 'APPROVED')
                // Approved recently (profession, registration or practising application), or queued by staff
                ->where(fn ($q) => $q->where('sage_sync_status', 'PENDING')
                    ->orWhere('updated_at', '>=', $sinceDate)
                    ->orWhereHas('registration', fn ($r) => $r->where('updated_at', '>=', $sinceDate))
                    ->orWhereHas('applications', fn ($a) => $a->where('updated_at', '>=', $sinceDate)))
                ->whereNotNull('registrationnumber')
                ->where('registrationnumber', '!=', '')
                ->when($this->codes($request), fn ($q, $codes) => $q->whereIn('registrationnumber', $codes))
                ->whereHas('applications', fn ($q) => $q->where('status', 'APPROVED'))
                ->whereHas('registration', fn ($q) => $q->where('status', 'APPROVED'))
                ->where(fn ($q) => $this->pendingOrRetryable($q))
                // Failures go last, so a batch that keeps failing cannot hold up the rest of the queue
                ->orderByRaw(self::QUEUE_ORDER)
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->filter(fn ($profession) => $profession->customer)
                ->map(function ($profession) {
                    $customer = $profession->customer;
                    $fullName = trim($customer->name.' '.$customer->surname);

                    return [
                        'externalId' => trim($profession->registrationnumber),
                        'name' => $fullName,
                        'contact' => $fullName,
                        'email' => $customer->email,
                        'phone' => $customer->phone,
                        'vatNumber' => $customer->vat_number ?? null,
                        'physicalAddress' => $customer->address,
                        'createdUtc' => ($profession->updated_at ?? $customer->created_at)->toIso8601String(),
                    ];
                })
                ->values();

            return response()->json($customers);
        } catch (\Exception $e) {
            Log::error('SageConnector: getPendingCustomers failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * GET /api/connector/orders/pending
     *
     * PAID invoices awaiting creation in Sage, for customers already synced to Sage.
     * Query: since (datetime, default 7 days ago), limit.
     */
    public function getPendingOrders(Request $request)
    {
        try {
            $sinceDate = Carbon::parse($request->input('since', Carbon::now()->subDays(7)->toIso8601String()));
            $limit = min(max((int) $request->input('limit', 100), 1), 500);

            $invoices = Invoice::query()
                ->where('status', 'PAID')
                // Paid recently (an old invoice settled today counts), or queued by staff
                ->where(fn ($q) => $q->where('sage_sync_status', 'PENDING')
                    ->orWhere('created_at', '>=', $sinceDate)
                    ->orWhereHas('receipts', fn ($r) => $r->where('created_at', '>=', $sinceDate)))
                ->whereHas('customer.customerprofessions', function ($query) use ($request) {
                    $query->where('sage_sync_status', 'SYNCED')
                        ->whereNotNull('sage_customer_code')
                        ->when($this->codes($request), fn ($q, $codes) => $q->whereIn('sage_customer_code', $codes));
                })
                ->where(fn ($query) => $this->pendingOrRetryable($query))
                ->orderByRaw(self::QUEUE_ORDER)
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->map(function ($invoice) {
                    // The Sage customer code of the invoice's customer.
                    $profession = Customerprofession::where('customer_id', $invoice->customer_id)
                        ->where('sage_sync_status', 'SYNCED')
                        ->whereNotNull('sage_customer_code')
                        ->orderBy('id')
                        ->first();

                    if (! $profession) {
                        return null;
                    }

                    $description = $invoice->description ?: 'Service Fee';

                    return [
                        'externalId' => $invoice->invoice_number,
                        'customerExternalId' => $profession->sage_customer_code,
                        'sageCustomerCode' => $profession->sage_customer_code,
                        'orderDate' => $invoice->created_at->toIso8601String(),
                        'reference' => $invoice->invoice_number,
                        'source' => $invoice->source,
                        'description' => $description,
                        'lines' => [[
                            'stockCode' => 'SERVICE-'.strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $description), '-')),
                            'description' => $description,
                            'quantity' => 1,
                            'unitPrice' => (float) $invoice->amount,
                        ]],
                    ];
                })
                ->filter()
                ->values();

            return response()->json($invoices);
        } catch (\Exception $e) {
            Log::error('SageConnector: getPendingOrders failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * GET /api/connector/receipts/pending
     *
     * Receipts of PAID invoices that are already in Sage and whose receipt has not been posted yet,
     * so each can be posted and allocated to its Sage invoice. One line per receipt: a part payment or an
     * invoice settled from several deposits gives several receipts.
     * Query: since (datetime, default 7 days ago), limit, codes. externalId is unique per receipt.
     */
    public function getPendingReceipts(Request $request)
    {
        try {
            $sinceDate = Carbon::parse($request->input('since', Carbon::now()->subDays(7)->toIso8601String()));
            $limit = min(max((int) $request->input('limit', 100), 1), 500);
            $codes = $this->codes($request);

            $receipts = Receipt::query()
                ->with('invoice.currency', 'currency', 'suspense')
                ->where('created_at', '>=', $sinceDate)
                ->where('amount', '>', 0)
                ->whereHas('invoice', function ($query) use ($codes) {
                    $query->where('status', 'PAID')
                        ->where('sage_sync_status', 'SYNCED')
                        ->whereNotNull('sage_invoice_number')
                        ->when($codes, fn ($q) => $q->whereHas('customer.customerprofessions', fn ($c) => $c->whereIn('sage_customer_code', $codes)));
                })
                ->where(fn ($query) => $this->pendingOrRetryable($query))
                ->orderByRaw("CASE WHEN sage_sync_status = 'FAILED' THEN 1 ELSE 0 END")
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->map(function ($receipt) use ($codes) {
                    $profession = Customerprofession::where('customer_id', $receipt->invoice->customer_id)
                        ->where('sage_sync_status', 'SYNCED')
                        ->whereNotNull('sage_customer_code')
                        ->when($codes, fn ($q) => $q->whereIn('sage_customer_code', $codes))
                        ->orderBy('id')
                        ->first();

                    if (! $profession) {
                        return null;
                    }

                    return [
                        'externalId' => 'RCT-'.$receipt->id,
                        'receiptNumber' => $receipt->receipt_number,
                        'customerCode' => $profession->sage_customer_code,
                        'invoiceNumber' => $receipt->invoice->invoice_number,
                        'sageInvoiceNumber' => $receipt->invoice->sage_invoice_number,
                        'receiptDate' => $receipt->created_at->toIso8601String(),
                        'amount' => (float) $receipt->amount,
                        'currency' => $receipt->currency->name ?? null,
                        'invoiceCurrency' => $receipt->invoice->currency->name ?? null,
                        // where the money came from, e.g. BANK, PAYNOW, CASH
                        'paymentMethod' => $receipt->suspense ? strtoupper((string) $receipt->suspense->source) : null,
                        'reference' => $this->paymentReference($receipt),
                    ];
                })
                ->filter()
                ->values();

            return response()->json($receipts);
        } catch (\Exception $e) {
            Log::error('SageConnector: getPendingReceipts failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /** For bank money, the bank's own reference helps the accountant match it; otherwise the receipt number. */
    private function paymentReference(Receipt $receipt): string
    {
        $suspense = $receipt->suspense;
        if ($suspense && strtolower((string) $suspense->source) === 'bank') {
            $transaction = Banktransaction::find($suspense->source_id);
            if ($transaction) {
                return trim($transaction->statement_reference.' '.$transaction->source_reference);
            }
        }

        return (string) $receipt->receipt_number;
    }

    /**
     * POST /api/connector/ack
     *
     * Receives acknowledgment of sync success/failure from Sage.
     */
    public function receiveAck(Request $request)
    {
        try {
            $validated = $request->validate([
                'externalId' => 'required|string',
                'kind' => 'required|string|in:customer,order,receipt',
                'success' => 'required|boolean',
                'sageReference' => 'nullable|string',
                'errorMessage' => 'nullable|string',
                'processedUtc' => 'required|date',
            ]);

            if ($validated['kind'] === 'receipt') {
                $receipt = preg_match('/^RCT-(\d+)$/', $validated['externalId'], $m) ? Receipt::find($m[1]) : null;

                if ($receipt) {
                    $receipt->forceFill([
                        'sage_sync_status' => $validated['success'] ? 'SYNCED' : 'FAILED',
                        'sage_receipt_number' => $validated['sageReference'] ?? $receipt->sage_receipt_number,
                        'sage_sync_error' => $validated['errorMessage'] ?? null,
                        'sage_synced_at' => Carbon::parse($validated['processedUtc']),
                    ])->save();
                } else {
                    Log::warning('SageConnector: Receipt not found for ack', ['externalId' => $validated['externalId']]);
                }
            } elseif ($validated['kind'] === 'customer') {
                $profession = $this->findProfessionByCode($validated['externalId']);

                if ($profession) {
                    $profession->update([
                        'sage_sync_status' => $validated['success'] ? 'SYNCED' : 'FAILED',
                        'sage_customer_code' => $validated['sageReference'] ?? $validated['externalId'],
                        'sage_sync_error' => $validated['errorMessage'] ?? null,
                        'sage_synced_at' => Carbon::parse($validated['processedUtc']),
                    ]);
                } else {
                    Log::warning('SageConnector: Customer not found for ack', ['externalId' => $validated['externalId']]);
                }
            } else {
                $invoice = Invoice::where('invoice_number', $validated['externalId'])->first();

                if ($invoice) {
                    $invoice->update([
                        'sage_sync_status' => $validated['success'] ? 'SYNCED' : 'FAILED',
                        'sage_invoice_number' => $validated['sageReference'] ?? $invoice->sage_invoice_number,
                        'sage_sync_error' => $validated['errorMessage'] ?? null,
                        'sage_synced_at' => Carbon::parse($validated['processedUtc']),
                    ]);
                } else {
                    Log::warning('SageConnector: Invoice not found for ack', ['externalId' => $validated['externalId']]);
                }
            }

            return response()->json(['message' => 'Acknowledgment received'], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('SageConnector: receiveAck failed', ['error' => $e->getMessage(), 'request' => $request->all()]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * POST /api/connector/invoices
     *
     * Receives an invoice snapshot read from Sage. Matched to a portal invoice by the
     * Sage invoice number, or by externalId (the portal invoice number we supplied).
     * A Sage invoice for a customer that is not in the portal gets a 404 and is skipped.
     */
    public function receiveInvoice(Request $request)
    {
        try {
            $validated = $request->validate([
                'invoiceNumber' => 'required|string',
                'customerCode' => 'required|string',
                'invoiceDate' => 'required|date',
                'totalExclTax' => 'required|numeric',
                'totalTax' => 'required|numeric',
                'totalInclTax' => 'required|numeric',
                'amountOutstanding' => 'required|numeric',
                'status' => 'required|string',
                'externalId' => 'nullable|string',
            ]);

            $profession = $this->findProfessionByCode($validated['customerCode']);

            if (! $profession) {
                return response()->json(['error' => 'Customer not found'], 404);
            }

            $invoice = Invoice::where('sage_invoice_number', $validated['invoiceNumber'])->first();
            if (! $invoice && ! empty($validated['externalId'])) {
                $invoice = Invoice::where('invoice_number', $validated['externalId'])
                    ->where('customer_id', $profession->customer_id)
                    ->first();
            }

            if (! $invoice) {
                // A Sage invoice for this customer that did not originate in the portal.
                return response()->json(['message' => 'Invoice not tracked in portal'], 200);
            }

            $invoice->update([
                'sage_invoice_number' => $validated['invoiceNumber'],
                'sage_total_excl_tax' => $validated['totalExclTax'],
                'sage_total_tax' => $validated['totalTax'],
                'sage_total_incl_tax' => $validated['totalInclTax'],
                'sage_outstanding' => $validated['amountOutstanding'],
                'sage_status' => $validated['status'],
                'sage_invoice_date' => Carbon::parse($validated['invoiceDate']),
                'sage_last_updated_at' => now(),
            ]);

            return response()->json(['message' => 'Invoice received'], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('SageConnector: receiveInvoice failed', ['error' => $e->getMessage(), 'request' => $request->all()]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /**
     * POST /api/connector/statements
     *
     * Receives customer balance / ageing data from Sage.
     */
    public function receiveStatement(Request $request)
    {
        try {
            $validated = $request->validate([
                'customerCode' => 'required|string',
                'currentBalance' => 'required|numeric',
                'current' => 'required|numeric',
                'days30' => 'required|numeric',
                'days60' => 'required|numeric',
                'days90Plus' => 'required|numeric',
                'asOfUtc' => 'required|date',
            ]);

            $profession = $this->findProfessionByCode($validated['customerCode']);

            if (! $profession) {
                return response()->json(['error' => 'Customer not found'], 404);
            }

            DB::table('customer_sage_statements')->updateOrInsert(
                ['customer_id' => $profession->customer_id],
                [
                    'sage_customer_code' => $validated['customerCode'],
                    'current_balance' => $validated['currentBalance'],
                    'current' => $validated['current'],
                    'days_30' => $validated['days30'],
                    'days_60' => $validated['days60'],
                    'days_90_plus' => $validated['days90Plus'],
                    'as_of_date' => Carbon::parse($validated['asOfUtc']),
                    'updated_at' => now(),
                ]
            );

            return response()->json(['message' => 'Statement received'], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('SageConnector: receiveStatement failed', ['error' => $e->getMessage(), 'request' => $request->all()]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }
}
