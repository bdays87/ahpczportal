<?php

namespace App\Services;

use App\Models\Banktransaction;
use App\Models\Customer;
use App\Models\Customerprofession;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Suspense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The figures behind the official receipt, the customer statement and the finance reports.
 *
 * How money is recorded: every payment received (bank, cash, Paynow) is a "suspense" entry, the
 * customer's wallet. A receipt applies part of that money to an invoice. So on a statement the
 * invoices are the debits and the payments received are the credits; receipts only matter there
 * when money in one currency settles an invoice in another.
 */
class FinanceDocuments
{
    public const REPORTS = [
        'receipts' => 'Receipts issued',
        'payments' => 'Payments received',
        'outstanding' => 'Unpaid invoices',
    ];

    private const STAFF_PERMISSIONS = ['finance.access', 'invoices.access', 'reports.revenue.access'];

    public function isFinanceStaff(?User $user): bool
    {
        return $user !== null && collect(self::STAFF_PERMISSIONS)->contains(fn ($p) => $user->can($p));
    }

    /** Finance and customer-records staff see anyone; a practitioner sees only their own documents. */
    public function canViewCustomer(?User $user, $customerId): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->isFinanceStaff($user) || $user->can('customers.access')
            || ((int) ($user->customer?->customer_id) === (int) $customerId && $customerId);
    }

    public function registrationNumbers(?Customer $customer): string
    {
        if (! $customer) {
            return '';
        }
        $numbers = Customerprofession::where('customer_id', $customer->id)->pluck('registrationnumber')
            ->map(fn ($n) => trim((string) $n))->filter()->unique();

        return $numbers->isNotEmpty() ? $numbers->implode(', ') : (string) $customer->regnumber;
    }

    public static function fullName(?Customer $customer): string
    {
        return trim(($customer->name ?? '').' '.($customer->surname ?? ''));
    }

    /** How the money behind a wallet entry was paid, and the reference that identifies it. */
    public function paymentDetails(?Suspense $suspense): array
    {
        if (! $suspense) {
            return ['method' => '', 'reference' => ''];
        }
        $source = strtolower((string) $suspense->source);
        $reference = '';
        if ($source === 'bank' && ($transaction = Banktransaction::find($suspense->source_id))) {
            $reference = trim($transaction->statement_reference.' '.$transaction->source_reference);
        }
        $method = ['bank' => 'Bank transfer', 'cash' => 'Cash', 'paynow' => 'Paynow'][$source] ?? ucfirst($source);

        return ['method' => $method, 'reference' => $reference];
    }

    /** What a receipt is worth in the currency of its invoice. */
    private function inInvoiceCurrency(Receipt $receipt): float
    {
        $rate = (float) ($receipt->exchangerate->rate ?? 1);

        return (float) $receipt->amount / ($rate ?: 1);
    }

    // ---- official receipt ----------------------------------------------------

    public function receipt(Receipt $receipt): array
    {
        $receipt->loadMissing('invoice.currency', 'invoice.customer', 'currency', 'exchangerate', 'suspense');
        $invoice = $receipt->invoice;

        $paid = Receipt::with('exchangerate')->where('invoice_id', $receipt->invoice_id)->where('id', '<=', $receipt->id)->get()
            ->sum(fn ($r) => $this->inInvoiceCurrency($r));
        // "createdby" is the column holding the user id
        $creator = User::find($receipt->getAttribute('createdby'));

        return [
            'receipt' => $receipt,
            'invoice' => $invoice,
            'customer' => $invoice?->customer,
            'name' => self::fullName($invoice?->customer),
            'regnumbers' => $this->registrationNumbers($invoice?->customer),
            'currency' => $receipt->currency->name ?? '',
            'amount' => (float) $receipt->amount,
            'words' => $this->amountInWords((float) $receipt->amount, $receipt->currency->name ?? ''),
            'converted' => $invoice && $receipt->currency_id != $invoice->currency_id ? $this->inInvoiceCurrency($receipt) : null,
            'rate' => (float) ($receipt->exchangerate->rate ?? 1),
            'paidtodate' => $paid,
            'balance' => max(0, round((float) ($invoice->amount ?? 0) - $paid, 2)),
            'issuedby' => $creator ? trim($creator->name.' '.$creator->surname) : '',
        ] + $this->paymentDetails($receipt->suspense);
    }

    // ---- customer statement --------------------------------------------------

    /**
     * One ledger per currency. Positive balance: the customer owes it. Negative: credit on account.
     */
    public function statement(Customer $customer, ?string $from = null, ?string $to = null): array
    {
        $from = $this->date($from)?->startOfDay();
        $to = $this->date($to)?->endOfDay();
        $entries = collect();
        $add = function ($date, $currency, $type, $reference, $description, $debit, $credit) use ($entries) {
            $entries->push(compact('date', 'currency', 'type', 'reference', 'description') + ['debit' => (float) $debit, 'credit' => (float) $credit]);
        };

        $invoices = Invoice::with('currency', 'receipts.currency', 'receipts.exchangerate', 'receipts.suspense')
            ->where('customer_id', $customer->id)->get();

        foreach ($invoices as $invoice) {
            $currency = $invoice->currency->name ?? '';
            $add($invoice->created_at, $currency, 'Invoice', $invoice->invoice_number, $invoice->description ?: 'Invoice', $invoice->amount, 0);

            // Marked paid with no receipt behind it (for example records captured as already settled)
            if ($invoice->status === 'PAID' && $invoice->receipts->isEmpty() && (float) $invoice->amount > 0) {
                $add($invoice->created_at, $currency, 'Settlement', $invoice->invoice_number, 'Settled without a receipt on file', 0, $invoice->amount);
            }

            foreach ($invoice->receipts as $receipt) {
                $paidin = $receipt->currency->name ?? $currency;
                if (! $receipt->suspense) {
                    // The wallet entry is gone, so the receipt itself is the evidence of payment
                    $add($receipt->created_at, $paidin, 'Payment', $receipt->receipt_number, 'Payment receipted', 0, $receipt->amount);
                }
                if ($receipt->currency_id != $invoice->currency_id) {
                    $rate = rtrim(rtrim(number_format((float) ($receipt->exchangerate->rate ?? 1), 4, '.', ''), '0'), '.');
                    $add($receipt->created_at, $paidin, 'Transfer', $receipt->receipt_number, "Used to pay {$currency} invoice {$invoice->invoice_number}", $receipt->amount, 0);
                    $add($receipt->created_at, $currency, 'Transfer', $receipt->receipt_number, "Paid in {$paidin} at rate {$rate}", 0, $this->inInvoiceCurrency($receipt));
                }
            }
        }

        foreach (Suspense::with('currency')->where('customer_id', $customer->id)->get() as $payment) {
            $details = $this->paymentDetails($payment);
            $add($payment->created_at, $payment->currency->name ?? '', 'Payment', $details['reference'] ?: 'PAY-'.$payment->id,
                'Payment received'.($details['method'] ? ' - '.$details['method'] : ''), 0, $payment->amount);
        }

        $currencies = $entries->groupBy('currency')->sortKeys()->map(function (Collection $lines) use ($from, $to) {
            // Same moment: the charge first, then the money received, then how it was applied
            $order = ['Invoice' => 0, 'Payment' => 1, 'Transfer' => 2, 'Settlement' => 3];
            $lines = $lines->sortBy([fn ($a, $b) => [$a['date'], $order[$a['type']]] <=> [$b['date'], $order[$b['type']]]])->values();
            $opening = $from ? $lines->filter(fn ($l) => $l['date'] && $l['date']->lt($from))->sum(fn ($l) => $l['debit'] - $l['credit']) : 0;
            $balance = $opening;
            $rows = $lines->filter(fn ($l) => (! $from || ($l['date'] && $l['date']->gte($from))) && (! $to || ! $l['date'] || $l['date']->lte($to)))
                ->values()->map(function ($l) use (&$balance) {
                    $balance = round($balance + $l['debit'] - $l['credit'], 2);

                    return $l + ['balance' => $balance];
                });

            return [
                'opening' => round($opening, 2),
                'rows' => $rows,
                'debit' => round($rows->sum('debit'), 2),
                'credit' => round($rows->sum('credit'), 2),
                'closing' => round($balance, 2),
            ];
        });

        return [
            'customer' => $customer,
            'name' => self::fullName($customer),
            'regnumbers' => $this->registrationNumbers($customer),
            'from' => $from,
            'to' => $to ?? now(),
            'currencies' => $currencies,
        ];
    }

    // ---- finance reports -----------------------------------------------------

    /**
     * @return array{title:string, period:string, columns:array, money:array, rows:Collection, totals:array}
     */
    public function report(string $type, ?string $from = null, ?string $to = null, ?string $search = null): array
    {
        abort_unless(isset(self::REPORTS[$type]), 404);
        $from = $this->date($from);
        $to = $this->date($to);
        $search = trim((string) $search);

        $period = fn ($query) => $query
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()));
        $person = fn ($q) => $q->whereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$search}%"])
            ->orWhere('regnumber', 'like', "%{$search}%")
            ->orWhereHas('customerprofessions', fn ($p) => $p->where('registrationnumber', 'like', "%{$search}%"));

        $report = match ($type) {
            'receipts' => $this->receiptsReport($period, $person, $search),
            'payments' => $this->paymentsReport($period, $person, $search),
            'outstanding' => $this->outstandingReport($period, $person, $search),
        };

        $label = ($from ? $from->format('d M Y') : 'Beginning').' to '.($to ?? now())->format('d M Y');

        return ['title' => self::REPORTS[$type], 'period' => $label] + $report;
    }

    private function receiptsReport(callable $period, callable $person, string $search): array
    {
        $receipts = $period(Receipt::with('invoice.customer.customerprofessions', 'currency', 'suspense'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$search}%")
                ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$search}%")->orWhereHas('customer', $person))))
            ->orderBy('created_at')->orderBy('id')->get();

        $issuers = User::whereIn('id', $receipts->pluck('createdby')->filter()->unique())->get()
            ->mapWithKeys(fn ($u) => [$u->id => trim($u->name.' '.$u->surname)]);

        $rows = $receipts->map(function ($r) use ($issuers) {
            $details = $this->paymentDetails($r->suspense);
            $customer = $r->invoice?->customer;

            return [
                'id' => $r->id,
                'cells' => [
                    $r->created_at?->format('d M Y'), $r->receipt_number, self::fullName($customer), $this->numbersOf($customer),
                    $r->invoice?->invoice_number, $r->invoice?->description, $details['method'], $details['reference'],
                    $issuers[$r->getAttribute('createdby')] ?? '',
                    $r->currency->name ?? '', (float) $r->amount,
                ],
                'currency' => $r->currency->name ?? '',
                'method' => $details['method'] ?: 'Other',
                'amount' => (float) $r->amount,
            ];
        });

        return [
            'columns' => ['Date', 'Receipt no.', 'Customer', 'Reg. no.', 'Invoice', 'Description', 'Method', 'Reference', 'Issued by', 'Currency', 'Amount'],
            'money' => [10],
            'rows' => $rows,
            'totals' => $this->totals($rows, 'method'),
        ];
    }

    private function paymentsReport(callable $period, callable $person, string $search): array
    {
        $payments = $period(Suspense::with('customer.customerprofessions', 'currency', 'receipts'))
            ->when($search !== '', fn ($q) => $q->whereHas('customer', $person))
            ->orderBy('created_at')->orderBy('id')->get();

        $rows = $payments->map(function ($p) {
            $details = $this->paymentDetails($p);
            $used = (float) $p->receipts->sum('amount');

            return [
                'id' => $p->id,
                'cells' => [
                    $p->created_at?->format('d M Y'), self::fullName($p->customer), $this->numbersOf($p->customer),
                    $details['method'], $details['reference'], $p->currency->name ?? '',
                    (float) $p->amount, $used, round((float) $p->amount - $used, 2),
                ],
                'currency' => $p->currency->name ?? '',
                'method' => $details['method'] ?: 'Other',
                'amount' => (float) $p->amount,
            ];
        });

        return [
            'columns' => ['Date', 'Customer', 'Reg. no.', 'Method', 'Reference', 'Currency', 'Received', 'Used on invoices', 'Not yet used'],
            'money' => [6, 7, 8],
            'rows' => $rows,
            'totals' => $this->totals($rows, 'method'),
        ];
    }

    private function outstandingReport(callable $period, callable $person, string $search): array
    {
        $invoices = $period(Invoice::with('customer.customerprofessions', 'currency', 'receipts.exchangerate'))
            ->where('status', '!=', 'PAID')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('invoice_number', 'like', "%{$search}%")->orWhereHas('customer', $person)))
            ->orderBy('created_at')->orderBy('id')->get();

        $rows = $invoices->map(function ($i) {
            $paid = round($i->receipts->sum(fn ($r) => $this->inInvoiceCurrency($r)), 2);
            $balance = round((float) $i->amount - $paid, 2);

            return [
                'id' => $i->id,
                'cells' => [
                    $i->created_at?->format('d M Y'), $i->invoice_number, self::fullName($i->customer), $this->numbersOf($i->customer),
                    $i->description, $i->status === 'AWAITING' ? 'Proof awaiting check' : 'Unpaid',
                    $i->created_at ? (int) $i->created_at->diffInDays(now()) : '', $i->currency->name ?? '',
                    (float) $i->amount, $paid, $balance,
                ],
                'currency' => $i->currency->name ?? '',
                'method' => null,
                'amount' => $balance,
            ];
        })->filter(fn ($row) => $row['amount'] > 0)->values();

        return [
            'columns' => ['Date', 'Invoice', 'Customer', 'Reg. no.', 'Description', 'Status', 'Days old', 'Currency', 'Amount', 'Paid', 'Balance'],
            'money' => [8, 9, 10],
            'rows' => $rows,
            'totals' => $this->totals($rows, null),
        ];
    }

    private function numbersOf(?Customer $customer): string
    {
        if (! $customer) {
            return '';
        }
        $numbers = $customer->customerprofessions->pluck('registrationnumber')->map(fn ($n) => trim((string) $n))->filter()->unique();

        return $numbers->isNotEmpty() ? $numbers->implode(', ') : (string) $customer->regnumber;
    }

    /** Totals are never added across currencies. */
    private function totals(Collection $rows, ?string $breakdown): array
    {
        return $rows->groupBy('currency')->sortKeys()->map(fn (Collection $group) => [
            'count' => $group->count(),
            'total' => round($group->sum('amount'), 2),
            'breakdown' => $breakdown
                ? $group->groupBy($breakdown)->sortKeys()->map(fn ($g) => round($g->sum('amount'), 2))->all()
                : [],
        ])->all();
    }

    // ---- helpers -------------------------------------------------------------

    /** The council logo as an inline image, scaled down so the PDFs stay small. */
    public static function logo(): ?string
    {
        $file = public_path(config('app.logo'));
        if (! is_file($file)) {
            return null;
        }
        $data = file_get_contents($file);
        $type = mime_content_type($file);

        if (function_exists('imagecreatefromstring') && ($image = @imagecreatefromstring($data)) && imagesy($image) > 180) {
            $width = (int) round(imagesx($image) * 180 / imagesy($image));
            // draw onto white, the colour of the page
            $small = imagecreatetruecolor($width, 180);
            imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
            imagecopyresampled($small, $image, 0, 0, 0, 0, $width, 180, imagesx($image), imagesy($image));
            ob_start();
            imagepng($small);
            $data = ob_get_clean();
            $type = 'image/png';
        }

        return 'data:'.$type.';base64,'.base64_encode($data);
    }

    /** A date typed in a filter or a link; anything unreadable is ignored. */
    private function date(?string $value): ?Carbon
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }

    public function amountInWords(float $amount, string $currency): string
    {
        $cents = (int) round(abs($amount) * 100);
        $words = trim($currency.' '.$this->numberInWords(intdiv($cents, 100)));
        if ($cents % 100) {
            $words .= ' and '.$this->numberInWords($cents % 100).' cents';
        }

        return $words.' only';
    }

    private function numberInWords(int $n): string
    {
        $ones = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
        if ($n < 20) {
            return $ones[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? '-'.$ones[$n % 10] : '');
        }
        if ($n < 1000) {
            return $ones[intdiv($n, 100)].' hundred'.($n % 100 ? ' and '.$this->numberInWords($n % 100) : '');
        }
        foreach ([1000000000 => 'billion', 1000000 => 'million', 1000 => 'thousand'] as $size => $name) {
            if ($n >= $size) {
                $rest = $n % $size;

                return $this->numberInWords(intdiv($n, $size)).' '.$name.($rest ? ($rest < 100 ? ' and ' : ', ').$this->numberInWords($rest) : '');
            }
        }

        return (string) $n;
    }
}
