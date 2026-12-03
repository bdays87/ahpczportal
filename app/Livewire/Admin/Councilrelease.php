<?php

namespace App\Livewire\Admin;

use App\Models\Customerapplication;
use App\Services\CpdRequirement;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/** Approved practising certificates waiting for the Council to release them for download. */
class Councilrelease extends Component
{
    use Toast, WithPagination;

    public $search = '';

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(auth()->user()?->can('councilrelease.access'), 403);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Council release'],
        ];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function release($id)
    {
        if (! auth()->user()?->can('councilrelease.approve')) {
            $this->error('Only the Council can release practising certificates.');

            return;
        }
        $application = Customerapplication::where('status', 'APPROVED')->whereNull('council_released_at')->find($id);
        if (! $application) {
            $this->error('This certificate is not waiting for release.');

            return;
        }
        $application->update(['council_released_at' => now(), 'council_released_by' => auth()->id()]);
        $this->success('Released. The practitioner can now download the certificate.');
    }

    public function render()
    {
        $search = trim($this->search);
        $applications = Customerapplication::with('customerprofession.customer', 'customerprofession.profession', 'applicationtype')
            ->where('status', 'APPROVED')->whereNull('council_released_at')
            ->when($search, fn ($q) => $q->whereHas('customerprofession.customer', fn ($c) => $c->where('name', 'like', "%$search%")
                ->orWhere('surname', 'like', "%$search%")->orWhere('regnumber', 'like', "%$search%")))
            ->orderBy('id')->paginate(15);

        $cpd = $applications->getCollection()->mapWithKeys(fn ($a) => [$a->id => CpdRequirement::check($a->customerprofession_id, $a->year)]);

        return view('livewire.admin.councilrelease', ['applications' => $applications, 'cpd' => $cpd]);
    }
}
