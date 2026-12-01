<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\FinanceDocumentController;
use App\Models\Customer;
use App\Services\FinanceDocuments;
use Livewire\Component;
use Livewire\WithPagination;

/** Finance: receipts issued, payments received, unpaid invoices and customer statements. */
class Financereports extends Component
{
    use WithPagination;

    public $tab = 'receipts';

    public $from;

    public $to;

    public $search = '';

    public $customersearch = '';

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(app(FinanceDocuments::class)->isFinanceStaff(auth()->user()), 403);

        $this->from = now()->startOfMonth()->format('Y-m-d');
        $this->to = now()->format('Y-m-d');
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Finance Reports'],
        ];
    }

    public function updated()
    {
        $this->resetPage();
    }

    public function setTab($tab)
    {
        $this->tab = isset(FinanceDocuments::REPORTS[$tab]) || $tab === 'statements' ? $tab : 'receipts';
        // Unpaid invoices matter however old they are
        $this->from = $this->tab === 'outstanding' ? null : now()->startOfMonth()->format('Y-m-d');
        $this->search = '';
        $this->resetPage();
    }

    public function render()
    {
        $report = null;
        $page = null;
        $customers = collect();

        if ($this->tab === 'statements') {
            $term = trim((string) $this->customersearch);
            if (mb_strlen($term) >= 2) {
                $customers = Customer::with('customerprofessions')
                    ->where(fn ($q) => $q->whereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$term}%"])
                        ->orWhere('regnumber', 'like', "%{$term}%")
                        ->orWhereHas('customerprofessions', fn ($p) => $p->where('registrationnumber', 'like', "%{$term}%")))
                    ->orderBy('surname')->limit(25)->get();
            }
        } else {
            $report = app(FinanceDocuments::class)->report($this->tab, $this->from, $this->to, $this->search);
            // Newest first on screen; downloads run oldest first
            $rows = $report['rows']->reverse()->values();
            $page = new \Illuminate\Pagination\LengthAwarePaginator(
                $rows->forPage($this->getPage(), 25)->values(), $rows->count(), 25, $this->getPage()
            );
        }

        return view('livewire.admin.financereports', [
            'report' => $report,
            'page' => $page,
            'customers' => $customers,
            'query' => array_filter(['from' => $this->from, 'to' => $this->to, 'search' => trim((string) $this->search)]),
            'pdfallowed' => ! $report || $report['rows']->count() <= FinanceDocumentController::PDF_ROW_LIMIT,
        ]);
    }
}
