<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Services\Tracking\AuditDetails;
use App\Services\Tracking\FinanceAuditReport;
use Livewire\Component;
use Livewire\WithPagination;

/** Audit of invoices, receipts, payments, fees and accounts for the finance department. */
class Financeaudit extends Component
{
    use WithPagination;

    public $tab = 'activity';

    public $from;

    public $to;

    public $user = '';

    public $group = '';

    public $action = '';

    public $search = '';

    public $exception = '';

    public bool $modal = false;

    public $selectedId = null;

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(FinanceAuditReport::canView(auth()->user()), 403);

        $this->from = now(config('tracking.timezone'))->startOfMonth()->format('Y-m-d');
        $this->to = now(config('tracking.timezone'))->format('Y-m-d');
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Finance Audit'],
        ];
    }

    public function updating($name)
    {
        if (in_array($name, ['from', 'to', 'user', 'group', 'action', 'search', 'exception'], true)) {
            $this->resetPage();
        }
    }

    public function setTab($tab)
    {
        $this->tab = isset(FinanceAuditReport::VIEWS[$tab]) ? $tab : 'activity';
        $this->resetPage();
    }

    /** From the per-user view to that person's activity. */
    public function showUser(string $username)
    {
        $this->user = $username;
        $this->setTab('activity');
    }

    public function view($id)
    {
        $this->selectedId = (int) $id;
        $this->modal = true;
    }

    private function filters(): array
    {
        return ['view' => $this->tab, 'from' => $this->from, 'to' => $this->to, 'user' => $this->user, 'group' => $this->group,
            'action' => $this->action, 'search' => $this->search, 'exception' => $this->exception];
    }

    public function render()
    {
        abort_unless(FinanceAuditReport::canView(auth()->user()), 403);
        $report = app(FinanceAuditReport::class);

        $logs = $this->tab === 'users' ? null : $report->query($this->filters())->orderByDesc('id')->paginate(25);

        // Finance staff may open finance entries; only data-management administrators may open any entry
        $selected = $this->selectedId ? AuditLog::find($this->selectedId) : null;
        $financetables = array_merge(...array_values(config('tracking.finance_tables')));
        if ($selected && ! in_array($selected->table_name, $financetables, true) && ! auth()->user()->can('datamanagement.access')) {
            $selected = null;
        }
        $detail = $selected && $this->modal ? AuditDetails::for($selected) : null;
        if ($detail && ! auth()->user()->can('datamanagement.access')) {
            foreach (['together', 'insession'] as $key) {
                $detail[$key] = $detail[$key]->whereIn('table_name', $financetables)->values();
            }
        }

        return view('livewire.admin.financeaudit', [
            'logs' => $logs,
            'references' => $logs ? AuditDetails::references(collect($logs->items())) : [],
            'users' => $this->tab === 'users' ? $report->users($this->filters()) : null,
            'query' => array_filter($this->filters()),
            'detail' => $detail,
        ]);
    }
}
