<?php

namespace App\Livewire\Admin;

use App\Http\Middleware\VerifySageConnectorApiKey;
use App\Models\Customerprofession;
use App\Models\Invoice;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * The staff view of the Sage integration. The connector next to Sage collects records by itself
 * (about every minute); this page shows what happened and lets staff send or retry a record.
 * "Sending" only queues the record (status PENDING): the connector picks it up on its next call.
 */
class SageSyncStatus extends Component
{
    use WithPagination, Toast;

    public $activeTab = 'customers';

    public $filterStatus = 'all';

    public $search = '';

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(auth()->user()?->can('datamanagement.access'), 403);

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Sage Sync'],
        ];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function setTab($tab)
    {
        $this->activeTab = in_array($tab, ['invoices', 'receipts'], true) ? $tab : 'customers';
        $this->resetPage();
    }

    public function setFilter($status)
    {
        $this->filterStatus = $status;
        $this->resetPage();
    }

    /** Why a practitioner cannot go to Sage yet, or null when ready. */
    public function customerProblem(Customerprofession $profession): ?string
    {
        if (trim((string) $profession->registrationnumber) === '') {
            return 'No registration number yet';
        }
        if ($profession->status !== 'APPROVED') {
            return 'Profession not approved yet';
        }
        if (! $profession->registration()->where('status', 'APPROVED')->exists()
            && ! $profession->applications()->where('status', 'APPROVED')->exists()) {
            return 'Registration or practising application not approved yet';
        }

        return null;
    }

    /** Why a paid invoice cannot go to Sage yet, or null when ready. */
    public function invoiceProblem(Invoice $invoice): ?string
    {
        if ($invoice->status !== 'PAID') {
            return 'Invoice is not paid yet';
        }
        return $invoice->sageAccount() ? null : 'Send the customer to Sage first';
    }

    public function sendCustomer($professionId)
    {
        $profession = Customerprofession::find($professionId);
        if (! $profession) {
            return;
        }
        if ($problem = $this->customerProblem($profession)) {
            $this->error($problem.'.');

            return;
        }

        $profession->update(['sage_sync_status' => 'PENDING', 'sage_sync_error' => null]);
        $this->queued(trim((string) $profession->registrationnumber));
    }

    public function sendInvoice($invoiceId)
    {
        $invoice = Invoice::find($invoiceId);
        if (! $invoice) {
            return;
        }
        if ($invoice->sage_sync_status === 'SYNCED') {
            $this->error('This invoice is already in Sage.');

            return;
        }
        if ($problem = $this->invoiceProblem($invoice)) {
            $this->error($problem.'.');

            return;
        }

        $invoice->update(['sage_sync_status' => 'PENDING', 'sage_sync_error' => null]);
        $this->queued((string) $invoice->sageAccount()?->sage_customer_code);
    }

    /** Why a receipt cannot go to Sage yet, or null when ready. */
    public function receiptProblem(Receipt $receipt): ?string
    {
        $invoice = $receipt->invoice;
        if (! $invoice || $invoice->status !== 'PAID') {
            return 'Invoice is not paid yet';
        }
        if ($invoice->sage_sync_status !== 'SYNCED' || ! $invoice->sage_invoice_number) {
            return 'Waiting for its invoice to reach Sage';
        }

        return null;
    }

    public function sendReceipt($receiptId)
    {
        $receipt = Receipt::with('invoice')->find($receiptId);
        if (! $receipt) {
            return;
        }
        if ($receipt->sage_sync_status === 'SYNCED') {
            $this->error('This receipt is already in Sage.');

            return;
        }
        if ($problem = $this->receiptProblem($receipt)) {
            $this->error($problem.'.');

            return;
        }

        $receipt->forceFill(['sage_sync_status' => 'PENDING', 'sage_sync_error' => null])->save();
        $this->success('Queued. It should reach Sage within about a minute.');
    }

    private function queued(string ...$codes): void
    {
        $test = $this->connection()['codes'];
        if ($test && ! array_intersect($codes, $test)) {
            $this->warning('Queued, but the connector is in test mode and only sends: '.implode(', ', $test).'.');

            return;
        }

        $this->success('Queued. It should reach Sage within about a minute.');
    }

    public function retryAllFailed()
    {
        $query = match ($this->activeTab) {
            'customers' => Customerprofession::where('sage_sync_status', 'FAILED'),
            'receipts' => Receipt::where('sage_sync_status', 'FAILED'),
            default => Invoice::where('status', 'PAID')->where('sage_sync_status', 'FAILED'),
        };

        $count = $query->update(['sage_sync_status' => 'PENDING', 'sage_sync_error' => null]);

        $this->success($count.' queued to be sent again.');
    }

    /** Approved practitioners that have not reached Sage and are not already queued. */
    private function unsentCustomers()
    {
        // A number held by two different people would make one Sage account overwrite the other
        $shared = Customerprofession::whereNotNull('registrationnumber')->where('registrationnumber', '!=', '')
            ->groupBy('registrationnumber')->havingRaw('COUNT(DISTINCT customer_id) > 1')->pluck('registrationnumber');

        return Customerprofession::where('status', 'APPROVED')
            ->whereNotNull('registrationnumber')->where('registrationnumber', '!=', '')
            ->whereNotIn('registrationnumber', $shared)
            ->whereHas('customer')
            ->where(fn ($q) => $q->whereHas('registration', fn ($r) => $r->where('status', 'APPROVED'))
                ->orWhereHas('applications', fn ($a) => $a->where('status', 'APPROVED')))
            ->where(fn ($q) => $q->whereNull('sage_sync_status')->orWhere('sage_sync_status', 'FAILED'));
    }

    public function sendAllCustomers()
    {
        abort_unless(auth()->user()?->can('datamanagement.access'), 403);

        $connection = $this->connection();
        if (! $connection['online']) {
            $this->error('The connector is not connected, so nothing was queued.');

            return;
        }
        if ($connection['codes']) {
            $this->error('The connector is in test mode, so nothing was queued. Ask IT to switch test mode off first.');

            return;
        }

        // The change date is left alone, so these wait behind anyone approved from now on
        $count = $this->unsentCustomers()->toBase()->update(['sage_sync_status' => 'PENDING', 'sage_sync_error' => null]);

        $this->success($count.' queued. About 50 are sent each minute.');
    }

    /** Whether the connector has called recently, and whether it is limited to test customers. */
    private function connection(): array
    {
        $seen = Cache::get(VerifySageConnectorApiKey::HEARTBEAT);
        $at = isset($seen['at']) ? Carbon::parse($seen['at']) : null;
        $codes = array_values(array_filter(array_map('trim', explode(',', (string) ($seen['codes'] ?? '')))));

        $online = $at !== null && $at->gt(now()->subMinutes(3));

        return [
            'at' => $at,
            'online' => $online,
            'codes' => $codes,
            'checks' => $online ? $this->readiness($seen['report'] ?? null, $codes) : [],
        ];
    }

    /** Whether paid invoices have a Sage item, from the portal's Sage items page or the connector's own default. */
    private function itemCheck(bool $connectorDefault): array
    {
        $service = app(\App\Services\SageItems::class);
        $waiting = Invoice::where('status', 'PAID')->where(fn ($q) => $q->whereNull('sage_sync_status')->orWhereIn('sage_sync_status', ['PENDING', 'FAILED']))
            ->orderByDesc('id')->limit(200)->get();
        $missing = $waiting->filter(fn ($i) => ! $service->resolve($i)['matched'])->count();

        if ($missing === 0 && (\App\Models\SageItemCode::count() > 0 || $connectorDefault)) {
            return ['ok', 'Sage items are set for the paid invoices waiting.'];
        }
        if ($missing > 0 && $connectorDefault) {
            return ['warning', $missing.' paid invoice(s) have no item on the Sage items page; the connector\'s default item will be used.'];
        }

        return ['problem', $missing > 0
            ? $missing.' paid invoice(s) have no Sage item. Set them on Finance > Sage items.'
            : 'No Sage item is set for invoices. Set them on Finance > Sage items.'];
    }

    /** The checklist read before a demonstration: each line is ok, warning or problem, in plain words. */
    private function readiness(?array $report, array $codes): array
    {
        $testmode = ['warning', 'Test mode: new practitioners are not sent, only '.implode(', ', $codes).'.'];

        if ($report === null) {
            return array_merge([['problem', 'The connector on the Sage server is an old version. Ask IT to update it.']],
                $codes ? [$testmode] : []);
        }

        $checks = [
            $report['sageProblem']
                ? ['problem', 'Sage is not answering. '.$report['sageProblem']]
                : ['ok', 'Sage is answering.'],
            $this->itemCheck($report['itemCode']),
        ];

        if ($codes) {
            $checks[] = $testmode;
        } elseif ($report['lookbackDays'] > 31) {
            $checks[] = ['problem', 'Old records from the last '.$report['lookbackDays'].' days are being sent to Sage. Ask IT to lower this now.'];
        } else {
            $checks[] = ['ok', 'New and subscribing practitioners are sent automatically (records from the last '.$report['lookbackDays'].' day(s)).'];
        }

        return $checks;
    }

    private function applyFilter($query)
    {
        return match ($this->filterStatus) {
            'notsent' => $query->whereNull('sage_sync_status'),
            'queued' => $query->where('sage_sync_status', 'PENDING'),
            'synced' => $query->where('sage_sync_status', 'SYNCED'),
            'failed' => $query->where('sage_sync_status', 'FAILED'),
            default => $query,
        };
    }

    private function customers()
    {
        $search = trim($this->search);

        $query = Customerprofession::with(['customer', 'profession'])
            ->whereHas('customer')
            // Searching finds anyone, so staff can see why somebody has not gone through
            ->when($search === '', fn ($q) => $q->where('status', 'APPROVED')->whereNotNull('registrationnumber')->where('registrationnumber', '!=', ''))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('registrationnumber', 'like', "%{$search}%")
                        ->orWhere('sage_customer_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('regnumber', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$search}%"]));
                });
            });

        // Most recently queued, sent or changed first
        return $this->applyFilter($query)->orderByDesc('updated_at')->orderByDesc('id')->paginate(15);
    }

    private function invoices()
    {
        $search = trim($this->search);

        $query = Invoice::with(['customer', 'currency'])
            ->where('status', 'PAID')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('sage_invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('regnumber', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$search}%"])
                            ->orWhereHas('customerprofessions', fn ($p) => $p->where('registrationnumber', 'like', "%{$search}%")));
                });
            });

        return $this->applyFilter($query)->orderByDesc('updated_at')->orderByDesc('id')->paginate(15);
    }

    private function receipts()
    {
        $search = trim($this->search);

        $query = Receipt::with(['customer', 'currency', 'invoice', 'suspense'])
            ->whereHas('invoice', fn ($i) => $i->where('status', 'PAID'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('receipt_number', 'like', "%{$search}%")
                        ->orWhere('sage_receipt_number', 'like', "%{$search}%")
                        ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$search}%")
                            ->orWhere('sage_invoice_number', 'like', "%{$search}%"))
                        ->orWhereHas('customer', fn ($c) => $c->where('regnumber', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$search}%"]));
                });
            });

        return $this->applyFilter($query)->orderByDesc('updated_at')->orderByDesc('id')->paginate(15);
    }

    public function render()
    {
        $count = fn ($query) => [
            'synced' => (clone $query)->where('sage_sync_status', 'SYNCED')->count(),
            'queued' => (clone $query)->where('sage_sync_status', 'PENDING')->count(),
            'failed' => (clone $query)->where('sage_sync_status', 'FAILED')->count(),
        ];

        return view('livewire.admin.sage-sync-status', [
            'connection' => $this->connection(),
            'stats' => [
                'customers' => $count(Customerprofession::query()),
                'invoices' => $count(Invoice::where('status', 'PAID')),
                'receipts' => $count(Receipt::whereHas('invoice', fn ($i) => $i->where('status', 'PAID'))),
            ],
            'rows' => match ($this->activeTab) {
                'customers' => $this->customers(),
                'receipts' => $this->receipts(),
                default => $this->invoices(),
            },
            'unsent' => $this->activeTab === 'customers' ? $this->unsentCustomers()->count() : 0,
        ]);
    }
}
