<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Services\FinanceDocuments;
use App\Services\SageStatements;
use App\Services\Tracking\FinanceAuditReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Downloads of official receipts, customer statements and finance reports (PDF and Excel/CSV). */
class FinanceDocumentController extends Controller
{
    /** Larger reports are too heavy to lay out as a PDF; they download in Excel format. */
    public const PDF_ROW_LIMIT = 1500;

    public function __construct(private FinanceDocuments $documents) {}

    public function receipt(Request $request, Receipt $receipt)
    {
        abort_unless($this->documents->canViewCustomer($request->user(), $receipt->invoice?->customer_id), 403);

        return $this->pdf('pdf.finance.receipt', ['receipts' => [$this->documents->receipt($receipt)]],
            'Receipt-'.$receipt->receipt_number);
    }

    /** Every receipt of one invoice in a single file, one per page. */
    public function invoiceReceipts(Request $request, string $uuid)
    {
        $invoice = Invoice::with('receipts')->where('uuid', $uuid)->firstOrFail();
        abort_unless($this->documents->canViewCustomer($request->user(), $invoice->customer_id), 403);
        abort_if($invoice->receipts->isEmpty(), 404);

        return $this->pdf('pdf.finance.receipt',
            ['receipts' => $invoice->receipts->sortBy('id')->map(fn ($r) => $this->documents->receipt($r))->values()->all()],
            'Receipts-'.$invoice->invoice_number);
    }

    public function statement(Request $request, Customer $customer, string $format)
    {
        abort_unless($this->documents->canViewCustomer($request->user(), $customer->id), 403);

        $statement = $this->documents->statement($customer, $request->query('from'), $request->query('to'));
        $name = 'Statement-'.$statement['name'].'-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            return $this->pdf('pdf.finance.statement', $statement, $name);
        }

        $lines = [['Customer', $statement['name']], ['Registration no.', $statement['regnumbers']],
            ['Period', ($statement['from']?->format('d M Y') ?? 'Beginning').' to '.$statement['to']->format('d M Y')], []];
        foreach ($statement['currencies'] as $currency => $ledger) {
            $lines[] = [$currency.' account'];
            $lines[] = ['Date', 'Type', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'];
            $lines[] = ['', '', '', 'Opening balance', '', '', $ledger['opening']];
            foreach ($ledger['rows'] as $row) {
                $lines[] = [$row['date']?->format('d M Y'), $row['type'], $row['reference'], $row['description'],
                    $row['debit'] ?: '', $row['credit'] ?: '', $row['balance']];
            }
            $lines[] = ['', '', '', 'Closing balance', $ledger['debit'], $ledger['credit'], $ledger['closing']];
            $lines[] = [];
        }

        return $this->csv($lines, $name);
    }

    /** The statement held from Sage. With ?view=1 the PDF opens in the browser, ready to print. */
    public function sageStatement(Request $request, Customer $customer, string $format, SageStatements $sage)
    {
        abort_unless($this->documents->canViewCustomer($request->user(), $customer->id), 403);

        $accounts = $sage->accounts($customer)->filter(fn ($a) => $a->transactions_synced_at || $a->as_of_date)->values();
        abort_if($accounts->isEmpty(), 404, 'No Sage statement has been received for this customer yet.');

        $name = 'Sage-statement-'.FinanceDocuments::fullName($customer).'-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            $data = ['customer' => $customer, 'name' => FinanceDocuments::fullName($customer),
                'regnumbers' => $this->documents->registrationNumbers($customer), 'accounts' => $accounts];

            return $this->pdf('pdf.finance.sagestatement', $data, $name, 'portrait', $request->boolean('view'));
        }

        $lines = [['Customer', FinanceDocuments::fullName($customer)]];
        foreach ($accounts as $account) {
            $lines[] = [];
            $lines[] = ['Sage account', $account->sage_customer_code];
            if ($account->as_of_date) {
                $lines[] = ['Balance', $account->current_balance, 'as at '.$account->as_of_date->format('d M Y H:i')];
                $lines[] = ['0-30 days', $account->current];
                $lines[] = ['31-60 days', $account->days_30];
                $lines[] = ['61-90 days', $account->days_60];
                $lines[] = ['Over 90 days', $account->days_90_plus];
            }
            $lines[] = ['Date', 'Reference', 'Type', 'Description', 'Debit', 'Credit', 'Outstanding'];
            foreach ($account->transactions ?? [] as $line) {
                $lines[] = [substr((string) $line['date'], 0, 10), $line['reference'], $line['type'], $line['description'],
                    $line['debit'] ?: '', $line['credit'] ?: '', $line['outstanding'] ?: ''];
            }
        }

        return $this->csv($lines, $name);
    }

    public function report(Request $request, string $type, string $format)
    {
        abort_unless($this->documents->isFinanceStaff($request->user()), 403);

        $report = $this->documents->report($type, $request->query('from'), $request->query('to'), $request->query('search'));
        $name = str_replace(' ', '-', $report['title']).'-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            if ($report['rows']->count() > self::PDF_ROW_LIMIT) {
                return back()->with('error', 'Too many rows for a PDF. Choose a shorter period or download Excel.');
            }

            return $this->pdf('pdf.finance.report', $report, $name, 'landscape');
        }

        $lines = [[$report['title']], ['Period', $report['period']], [], $report['columns']];
        foreach ($report['rows'] as $row) {
            $lines[] = $row['cells'];
        }
        $lines[] = [];
        foreach ($report['totals'] as $currency => $total) {
            $lines[] = ['Total '.$currency, $total['total'], $total['count'].' records'];
            foreach ($total['breakdown'] as $method => $amount) {
                $lines[] = ['   '.$method, $amount];
            }
        }

        return $this->csv($lines, $name);
    }

    /** The finance audit views, as a PDF or Excel file. */
    public function financeAudit(Request $request, string $format, FinanceAuditReport $audit)
    {
        abort_unless(FinanceAuditReport::canView($request->user()), 403);

        $limit = $format === 'pdf' ? self::PDF_ROW_LIMIT : 20000;
        $report = $audit->download($request->only(['view', 'from', 'to', 'user', 'group', 'action', 'search', 'exception']), $limit + 1);
        $name = str_replace([':', ' '], ['', '-'], $report['title']).'-'.now()->format('Y-m-d');

        if ($report['rows']->count() > $limit) {
            return back()->with('error', 'Too many rows for one file. Choose a shorter period'.($format === 'pdf' ? ' or download Excel.' : '.'));
        }
        if ($format === 'pdf') {
            return $this->pdf('pdf.finance.report', $report, $name, 'landscape');
        }

        $lines = [[$report['title']], ['Period', $report['period']], [], $report['columns']];
        foreach ($report['rows'] as $row) {
            $lines[] = $row['cells'];
        }

        return $this->csv($lines, $name);
    }

    private function pdf(string $view, array $data, string $name, string $orientation = 'portrait', bool $inline = false)
    {
        // Embed only the characters used, which keeps the files small
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', $orientation)->setOption('isFontSubsettingEnabled', true);

        return $inline ? $pdf->stream($this->filename($name, 'pdf')) : $pdf->download($this->filename($name, 'pdf'));
    }

    /** CSV that Excel opens directly. */
    private function csv(array $lines, string $name)
    {
        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($lines as $line) {
                // Text that starts like a formula is quoted so Excel does not run it
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $line));
            }
            fclose($out);
        }, $this->filename($name, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filename(string $name, string $extension): string
    {
        return trim(preg_replace('/[^A-Za-z0-9\-]+/', '-', $name), '-').'.'.$extension;
    }
}
