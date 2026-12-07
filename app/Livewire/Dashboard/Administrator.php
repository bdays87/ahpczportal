<?php

namespace App\Livewire\Dashboard;

use App\Interfaces\iapplicationsessionInterface;
use App\Interfaces\idashboardInterface;
use App\Livewire\Admin\Pendingregnumbers;
use App\Models\Customerapplication;
use App\Models\Customerprofession;
use App\Models\Invoice;
use App\Models\Otherapplication;
use Livewire\Component;

class Administrator extends Component
{
    protected $dashboardRepo;

    protected $sessionRepo;

    public $breadcrumbs = [];

    public $selectedYear;

    public function boot(
        idashboardInterface $dashboardRepo,
        iapplicationsessionInterface $sessionRepo
    ): void {
        $this->dashboardRepo = $dashboardRepo;
        $this->sessionRepo = $sessionRepo;
    }

    public function mount(): void
    {
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home'],
        ];
        $this->selectedYear = date('Y');
    }

    public function getApplicationStatsProperty()
    {
        return $this->dashboardRepo->getApplicationStatistics($this->selectedYear);
    }

    public function getRegistrationStatsProperty()
    {
        return $this->dashboardRepo->getRegistrationStatistics($this->selectedYear);
    }

    public function getInvoiceStatsProperty()
    {
        return $this->dashboardRepo->getInvoiceStatistics($this->selectedYear);
    }

    public function getRecentApplicationsProperty()
    {
        return $this->dashboardRepo->getRecentApplications(10);
    }

    public function getApplicationSessionsProperty()
    {
        return $this->sessionRepo->getAll();
    }

    public function getApplicationsByProfessionProperty()
    {
        return $this->dashboardRepo->getApplicationsByProfession($this->selectedYear);
    }

    public function getApplicationsByRegistertypeProperty()
    {
        return $this->dashboardRepo->getApplicationsByRegistertype($this->selectedYear);
    }

    public function getApplicationsByCustomertypeProperty()
    {
        return $this->dashboardRepo->getApplicationsByCustomertype($this->selectedYear);
    }

    /** Work waiting for this person, only for screens they may open. */
    private function attention(): array
    {
        $user = auth()->user();
        $year = $this->selectedYear;
        $items = [];
        $add = function (bool $allowed, string $route, string $label, string $icon, \Closure $count) use (&$items) {
            if ($allowed) {
                $items[] = compact('route', 'label', 'icon') + ['count' => $count()];
            }
        };

        $add($user->can('registrations.access'), 'registrationapprovals.index', 'Registrations to approve', 'o-academic-cap',
            fn () => Customerprofession::where('status', 'AWAITING_REG')->where('year', $year)->count());
        $add($user->can('applications.access'), 'applicationapprovals.index', 'Applications to approve', 'o-document-check',
            fn () => Customerprofession::where('status', 'AWAITING_APP')->where('year', $year)->count());
        $add($user->can('renewalapprovals.access'), 'renewalapprovals.index', 'Subscriptions to approve', 'o-arrow-path',
            fn () => Customerapplication::where('status', 'AWAITING')->where('applicationtype_id', '!=', 1)->where('year', $year)->count());
        $add($user->can('councilrelease.access'), 'councilrelease.index', 'Certificates waiting for Council approval to download', 'o-shield-check',
            fn () => \App\Livewire\Admin\Councilrelease::waiting());
        $add($user->can('otherapplicationapproval.access'), 'otherapplicationapprovals.index', 'Other applications', 'o-clipboard-document-list',
            fn () => Otherapplication::where('status', 'AWAITING')->count());
        $add(Pendingregnumbers::maylist(), 'registrationnumbers.index', 'Waiting for a registration number', 'o-hashtag',
            fn () => Customerprofession::awaitingNumber()->count());
        $add($user->can('datamanagement.access'), 'sagesync.index', 'Failed to reach Sage', 'o-exclamation-triangle',
            fn () => Customerprofession::where('sage_sync_status', 'FAILED')->count() + Invoice::where('sage_sync_status', 'FAILED')->count());

        return $items;
    }

    /** Billed and paid per currency, kept apart because amounts in different currencies cannot be added. */
    private function money(): ?\Illuminate\Support\Collection
    {
        $user = auth()->user();
        if (! $user->can('invoices.access') && ! $user->can('finance.access') && ! $user->can('reports.revenue.access')) {
            return null;
        }

        return Invoice::with('currency')->where('year', $this->selectedYear)->whereNotIn('status', ['CANCELLED'])
            ->selectRaw("currency_id, COUNT(*) as number, SUM(amount) as billed, SUM(CASE WHEN status = 'PAID' THEN amount ELSE 0 END) as paid")
            ->groupBy('currency_id')->get()
            ->mapWithKeys(fn ($row) => [($row->currency->name ?? 'N/A') => [
                'count' => (int) $row->number, 'billed' => (float) $row->billed, 'paid' => (float) $row->paid,
                'unpaid' => (float) $row->billed - (float) $row->paid,
                'percent' => $row->billed > 0 ? (int) floor($row->paid / $row->billed * 100) : 0,
            ]]);
    }

    public function render()
    {
        return view('livewire.dashboard.administrator', [
            'attention' => $this->attention(),
            'money' => $this->money(),
            'applicationStats' => $this->applicationStats,
            'registrationStats' => $this->registrationStats,
            'invoiceStats' => $this->invoiceStats,
            'recentApplications' => $this->recentApplications,
            'applicationSessions' => $this->applicationSessions,
            'applicationsByProfession' => $this->applicationsByProfession,
            'applicationsByRegistertype' => $this->applicationsByRegistertype,
            'applicationsByCustomertype' => $this->applicationsByCustomertype,
        ]);
    }
}
