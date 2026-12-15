<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Banktransaction;
use App\Models\Customerprofession;
use App\Models\CustomerSageStatement;
use App\Models\Invoice;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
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

    /** Sage keeps an address as up to five lines of 40 characters; a longer line is refused. */
    private function sageAddress(?string $address): ?string
    {
        $lines = [];
        foreach (preg_split('/\R+/u', trim((string) $address)) as $part) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($part), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                foreach (mb_str_split($word, 40) as $piece) {
                    if ($line !== '' && mb_strlen($line.' '.$piece) > 40) {
                        $lines[] = $line;
                        $line = '';
                    }
                    $line = ltrim($line.' '.$piece);
                }
            }
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines ? implode("\n", array_slice($lines, 0, 5)) : null;
    }

    /**
     * GET /api/connector/customers/pending
     *
     * Customer professions awaiting sync to Sage. Query: since (datetime, default 7 days
     * ago), limit. Only APPROVED professions that have an APPROVED registration or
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
                // Some practitioner types are approved on registration alone, others through the application
                ->where(fn ($q) => $q->whereHas('registration', fn ($r) => $r->where('status', 'APPROVED'))
                    ->orWhereHas('applications', fn ($a) => $a->where('status', 'APPROVED')))
                ->where(fn ($q) => $this->pendingOrRetryable($q))
                // Failures go last, so a batch that keeps failing cannot hold up the rest of the queue
                ->orderByRaw("CASE WHEN sage_sync_status = 'FAILED' THEN 1 ELSE 0 END")
                ->orderByDesc('updated_at')
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->filter(fn ($profession) => $profession->customer)
                ->unique(fn ($profession) => trim($profession->registrationnumber))
                ->map(function ($profession) {
                    $customer = $profession->customer;
                    $fullName = trim($customer->name.' '.$customer->surname);

                    return [
                        'externalId' => trim($profession->registrationnumber),
                        'name' => $fullName,
                        'contact' => mb_substr($fullName, 0, 30),
                        'email' => $customer->email,
                        'phone' => $customer->phone ? mb_substr(trim($customer->phone), 0, 25) : null,
                        'vatNumber' => $customer->vat_number ?? null,
                        'physicalAddress' => $this->sageAddress($customer->address),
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

    /** What an invoice is for, e.g. "New Application: Clinical Scientist" or the name of the service. */
    private function purpose(Invoice $invoice, array $item): string
    {
        if ($item['service']) {
            return (string) (\App\Models\Otherservice::whereKey($item['service'])->value('name') ?: $invoice->description);
        }
        $fee = in_array($item['kind'], ['renewal', 'maintenance'], true) ? ($item['kind'] === 'renewal' ? 'Subscription' : 'Maintenance') : ($invoice->description ?: 'Service Fee');
        $profession = $item['profession'] ? \App\Models\Profession::whereKey($item['profession'])->value('name') : null;

        return $profession ? $fee.': '.$profession : $fee;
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
                ->with('currency')
                ->where('status', 'PAID')
                // Paid or approved recently, or queued by staff
                ->where(fn ($q) => $q->where('sage_sync_status', 'PENDING')
                    ->orWhere(fn ($recent) => $recent->activeSince($sinceDate)))
                ->withSageAccount($this->codes($request))
                ->where(fn ($query) => $this->pendingOrRetryable($query))
                ->orderByRaw(self::QUEUE_ORDER)
                ->orderBy('id')
                ->limit($limit)
                ->get()
                ->map(function ($invoice) use ($request) {
                    $profession = $invoice->sageAccount($this->codes($request));

                    if (! $profession) {
                        return null;
                    }

                    $description = $invoice->description ?: 'Service Fee';
                    $item = app(\App\Services\SageItems::class)->resolve($invoice);

                    return [
                        'externalId' => $invoice->invoice_number,
                        'customerExternalId' => $profession->sage_customer_code,
                        'sageCustomerCode' => $profession->sage_customer_code,
                        'orderDate' => $invoice->created_at->toIso8601String(),
                        // USD or ZWG, so Chips posts the invoice in the right currency
                        'currency' => strtoupper((string) ($invoice->currency->name ?? '')) ?: null,
                        // What was paid for, with the portal invoice number, so it can be read in Sage
                        'reference' => rtrim(mb_substr($invoice->invoice_number.' '.$this->purpose($invoice, $item), 0, 40)), // Sage allows 40
                        'source' => $invoice->source,
                        'description' => $description,
                        'lines' => [[
                            // A code set on the Sage items page is used as it is; otherwise the older generated one,
                            // which the connector's own settings may still map
                            'stockCode' => $item['matched'] ? $item['code'] : 'SERVICE-'.strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $description), '-')),
                            'stockCodeFixed' => $item['matched'],
                            'feeKind' => $item['kind'],
                            'professionId' => $item['profession'],
                            'serviceId' => $item['service'],
                            'taxRateCode' => $item['tax'],
                            'description' => mb_substr($this->purpose($invoice, $item).' - '.$invoice->invoice_number, 0, 100),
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

                    $method = $receipt->suspense ? strtoupper((string) $receipt->suspense->source) : null;
                    $currency = strtoupper((string) ($receipt->currency->name ?? ''));
                    // For bank money, which bank it came through (First Capital, NMB, ...)
                    $bankId = null;
                    if ($method === 'BANK') {
                        $bankId = Banktransaction::whereKey($receipt->suspense->source_id)->value('bank_id');
                    }
                    $cash = \App\Models\SageCashAccount::resolve($currency, $method, $bankId ? (int) $bankId : null);

                    if (! $cash) {
                        // Finance has not said which Sage cash account this money goes to. Say so on the receipt and hold it back.
                        $bankName = $bankId ? \App\Models\Bank::whereKey($bankId)->value('name') : null;
                        $why = 'No Sage cash account is set for '.($currency ?: 'this currency').($bankName ? ' / '.$bankName : ($method ? ' / '.$method : '')).'. Add it under Sage items.';
                        if ($receipt->sage_sync_error !== $why) {
                            $receipt->forceFill(['sage_sync_status' => 'FAILED', 'sage_sync_error' => $why, 'sage_synced_at' => now()->subHours(1)])->save();
                        }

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
                        'bankAccount' => $cash->account_code,
                        'transactionCode' => $cash->transaction_code ?: 'PM',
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
    /** POST /api/connector/cashbook-accounts: remember Sage's cashbook accounts and receipt codes for the Sage items page. */
    public function receiveCashbookAccounts(Request $request)
    {
        $accounts = collect($request->input('accounts', []))
            ->filter(fn ($a) => is_array($a) && trim((string) ($a['code'] ?? '')) !== '')
            ->map(fn ($a) => [
                'code' => mb_substr(trim((string) $a['code']), 0, 60),
                'description' => mb_substr(trim((string) ($a['description'] ?? '')), 0, 120),
                'isBank' => (bool) ($a['isBank'] ?? false),
            ])->unique('code')->values()->all();

        $codes = collect($request->input('transactionCodes', []))
            ->filter(fn ($c) => is_array($c) && trim((string) ($c['code'] ?? '')) !== '')
            ->map(fn ($c) => [
                'code' => mb_substr(trim((string) $c['code']), 0, 20),
                'description' => mb_substr(trim((string) ($c['description'] ?? '')), 0, 120),
                'isDebit' => (bool) ($c['isDebit'] ?? false),
            ])->unique('code')->values()->all();

        // An empty answer never wipes a good list
        if ($accounts) {
            Cache::forever('sage.cashbook', ['accounts' => $accounts, 'codes' => $codes, 'at' => now()->toIso8601String()]);
        }

        return response()->json(['success' => true, 'accounts' => count($accounts), 'codes' => count($codes)]);
    }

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
                $professions = Customerprofession::where('sage_customer_code', $validated['externalId'])
                    ->orWhere('registrationnumber', $validated['externalId'])
                    ->orWhereRaw('TRIM(registrationnumber) = ?', [$validated['externalId']])->get();

                foreach ($professions as $profession) {
                    $profession->update([
                        'sage_sync_status' => $validated['success'] ? 'SYNCED' : 'FAILED',
                        'sage_customer_code' => $validated['sageReference'] ?? $validated['externalId'],
                        'sage_sync_error' => $validated['errorMessage'] ?? null,
                        'sage_synced_at' => Carbon::parse($validated['processedUtc']),
                    ]);
                }

                if ($professions->isEmpty()) {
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

            // One row per Sage account, so a customer's other professions are not overwritten
            CustomerSageStatement::updateOrCreate(
                ['customer_id' => $profession->customer_id, 'sage_customer_code' => $validated['customerCode']],
                $this->balanceColumns($validated),
            );

            return response()->json(['message' => 'Statement received'], 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('SageConnector: receiveStatement failed', ['error' => $e->getMessage(), 'request' => $request->all()]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    /** Sage's UTC timestamp, stored in the portal's time zone. */
    private function localTime(?string $value): Carbon
    {
        return ($value ? Carbon::parse($value) : now())->setTimezone(config('app.timezone'));
    }

    private function balanceColumns(array $balance): array
    {
        return [
            'current_balance' => $balance['currentBalance'],
            'current' => $balance['current'],
            'days_30' => $balance['days30'],
            'days_60' => $balance['days60'],
            'days_90_plus' => $balance['days90Plus'],
            'as_of_date' => $this->localTime($balance['asOfUtc'] ?? null),
        ];
    }

    private const ZERO_BALANCE = ['current_balance' => 0, 'current' => 0, 'days_30' => 0, 'days_60' => 0, 'days_90_plus' => 0];

    /**
     * POST /api/connector/statements/complete
     *
     * Every customer code in Sage's balance list. Sage lists only non-zero balances, so an account we
     * hold a balance for that is no longer listed has been settled.
     */
    public function completeStatements(Request $request)
    {
        $validated = $request->validate([
            'codes' => 'required|array|min:1',
            'codes.*' => 'string',
            'asOfUtc' => 'nullable|date',
        ]);

        $listed = array_flip(array_map(fn ($c) => strtoupper(trim($c)), $validated['codes']));

        $settled = CustomerSageStatement::whereNotNull('as_of_date')
            ->where(fn ($q) => $q->where('current_balance', '!=', 0)->orWhere('current', '!=', 0)->orWhere('days_30', '!=', 0)
                ->orWhere('days_60', '!=', 0)->orWhere('days_90_plus', '!=', 0))
            ->get(['id', 'sage_customer_code'])
            ->reject(fn ($s) => isset($listed[strtoupper(trim((string) $s->sage_customer_code))]))
            ->pluck('id');

        CustomerSageStatement::whereIn('id', $settled)
            ->update(self::ZERO_BALANCE + ['as_of_date' => $this->localTime($validated['asOfUtc'] ?? null)]);

        return response()->json(['message' => 'Balances updated', 'settled' => $settled->count()], 200);
    }

    /**
     * GET /api/connector/statements/requests
     *
     * Statements asked for on a customer profile, oldest first. Reading does not change Sage, so the
     * connector's test code list does not limit these.
     */
    public function getStatementRequests(Request $request)
    {
        $limit = min(max((int) $request->input('limit', 20), 1), 100);

        return response()->json(CustomerSageStatement::whereNotNull('requested_at')
            ->orderBy('requested_at')->orderBy('id')->limit($limit)->get()
            ->map(fn ($s) => [
                'requestId' => $s->id,
                'requestedAt' => $s->requested_at->format('Y-m-d H:i:s'),
                'customerCode' => $s->sage_customer_code,
                'fromDate' => ($s->request_from ?? now()->startOfYear())->format('Y-m-d'),
                'toDate' => ($s->request_to ?? now())->format('Y-m-d'),
            ])->values());
    }

    /**
     * POST /api/connector/statements/transactions
     *
     * The answer to one request: the balance (null when Sage lists none) and the transaction lines,
     * or an error message to show on the profile.
     */
    public function receiveTransactions(Request $request)
    {
        $validated = $request->validate([
            'requestId' => 'required|integer',
            'requestedAt' => 'required|string',
            'fromDate' => 'required|date',
            'toDate' => 'required|date',
            'error' => 'nullable|string',
            'balance' => 'nullable|array',
            'balance.currentBalance' => 'required_with:balance|numeric',
            'balance.current' => 'required_with:balance|numeric',
            'balance.days30' => 'required_with:balance|numeric',
            'balance.days60' => 'required_with:balance|numeric',
            'balance.days90Plus' => 'required_with:balance|numeric',
            'balance.asOfUtc' => 'nullable|date',
            'transactions' => 'present|array',
            'transactions.*.date' => 'nullable|date',
            'transactions.*.reference' => 'nullable|string',
            'transactions.*.description' => 'nullable|string',
            'transactions.*.documentType' => 'nullable|string',
            'transactions.*.debit' => 'nullable|numeric',
            'transactions.*.credit' => 'nullable|numeric',
            'transactions.*.outstanding' => 'nullable|numeric',
        ]);

        $statement = CustomerSageStatement::find($validated['requestId']);

        if (! $statement) {
            return response()->json(['error' => 'Request not found'], 404);
        }

        if (! empty($validated['error'])) {
            $changes = ['sage_error' => mb_substr($validated['error'], 0, 500)];
        } else {
            $balance = $validated['balance'] ?? null;
            $changes = ($balance ? $this->balanceColumns($balance) : self::ZERO_BALANCE + ['as_of_date' => now()]) + [
                'sage_error' => null,
                'transactions' => collect($validated['transactions'])->map(fn ($t) => [
                    'date' => $t['date'] ?? null,
                    'reference' => $t['reference'] ?? '',
                    'type' => $t['documentType'] ?? '',
                    'description' => $t['description'] ?? '',
                    'debit' => (float) ($t['debit'] ?? 0),
                    'credit' => (float) ($t['credit'] ?? 0),
                    'outstanding' => (float) ($t['outstanding'] ?? 0),
                ])->sortBy('date')->values()->all(),
                'transactions_from' => $validated['fromDate'],
                'transactions_to' => $validated['toDate'],
                'transactions_synced_at' => now(),
            ];
        }

        // Leave a newer request (different dates, asked while this one was running) in the queue
        if ($statement->requested_at?->format('Y-m-d H:i:s') === $validated['requestedAt']
            && $statement->request_from?->format('Y-m-d') === Carbon::parse($validated['fromDate'])->format('Y-m-d')
            && $statement->request_to?->format('Y-m-d') === Carbon::parse($validated['toDate'])->format('Y-m-d')) {
            $changes['requested_at'] = null;
        }

        $statement->forceFill($changes)->save();

        return response()->json(['message' => 'Statement received'], 200);
    }
}
