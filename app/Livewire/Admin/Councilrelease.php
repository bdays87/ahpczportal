<?php

namespace App\Livewire\Admin;

use App\Models\Customerapplication;
use App\Models\Customerregistration;
use App\Services\CpdRequirement;
use Livewire\Component;
use Mary\Traits\Toast;

/** Approved registration and practising certificates waiting for the Council to release them for download. */
class Councilrelease extends Component
{
    use Toast;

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

    public static function waiting(): int
    {
        return Customerregistration::where('status', 'APPROVED')->whereNull('council_released_at')->whereHas('customerprofession.customer')->count()
            + Customerapplication::where('status', 'APPROVED')->whereNull('council_released_at')->whereHas('customerprofession.customer')->count();
    }

    public function release(string $type, $id)
    {
        if (! auth()->user()?->can('councilrelease.approve')) {
            $this->error('Only the Council can release certificates.');

            return;
        }
        $model = $type === 'practising' ? Customerapplication::class : Customerregistration::class;
        $certificate = $model::where('status', 'APPROVED')->whereNull('council_released_at')->find($id);
        if (! $certificate) {
            $this->error('This certificate is not waiting for release.');

            return;
        }
        $certificate->update(['council_released_at' => now(), 'council_released_by' => auth()->id()]);
        $this->success('Released. The practitioner can now download the certificate.');
    }

    public function releaseall()
    {
        if (! auth()->user()?->can('councilrelease.approve')) {
            $this->error('Only the Council can release certificates.');

            return;
        }
        $rows = collect($this->rows());
        foreach ($rows as $row) {
            $model = $row['type'] === 'practising' ? Customerapplication::class : Customerregistration::class;
            $model::whereKey($row['id'])->whereNull('council_released_at')->update(['council_released_at' => now(), 'council_released_by' => auth()->id()]);
        }
        $this->success($rows->count().' certificates released.');
    }

    private function rows(): array
    {
        $search = trim($this->search);
        $filter = fn ($q) => $q->when($search, fn ($q) => $q->whereHas('customerprofession.customer', fn ($c) => $c->where('name', 'like', "%$search%")
            ->orWhere('surname', 'like', "%$search%")->orWhere('regnumber', 'like', "%$search%")));

        $registrations = $filter(Customerregistration::with('customerprofession.customer', 'customerprofession.profession')
            ->where('status', 'APPROVED')->whereNull('council_released_at')->whereHas('customerprofession.customer'))->get()
            ->map(fn ($r) => ['type' => 'registration', 'id' => $r->id, 'model' => $r, 'when' => $r->registrationdate]);

        $applications = $filter(Customerapplication::with('customerprofession.customer', 'customerprofession.profession', 'applicationtype')
            ->where('status', 'APPROVED')->whereNull('council_released_at')->whereHas('customerprofession.customer'))->get()
            ->map(fn ($a) => ['type' => 'practising', 'id' => $a->id, 'model' => $a, 'when' => $a->registration_date]);

        return $registrations->concat($applications)->sortBy('id')->values()->all();
    }

    public function render()
    {
        $rows = $this->rows();
        $cpd = collect($rows)->filter(fn ($r) => $r['type'] === 'practising' && (int) $r['model']->applicationtype_id !== 1)
            ->mapWithKeys(fn ($r) => [$r['id'] => CpdRequirement::check($r['model']->customerprofession_id, $r['model']->year)]);

        return view('livewire.admin.councilrelease', ['rows' => $rows, 'cpd' => $cpd]);
    }
}
