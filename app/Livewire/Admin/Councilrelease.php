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

    public bool $conditionmodal = false;

    public $condition_id = null;

    public $condition_for = '';

    public $condition_text = '';

    public $condition_standard = '';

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

    public function opencondition($id)
    {
        if (! auth()->user()?->can('councilrelease.approve')) {
            $this->error('Only the Council can change the condition.');

            return;
        }
        $application = Customerapplication::with('customerprofession.customer', 'customerprofession.profession.conditions')->where('status', 'APPROVED')->find($id);
        if (! $application) {
            $this->error('This certificate was not found.');

            return;
        }
        $standard = $application->customerprofession?->profession?->conditions->where('customertype_id', $application->customerprofession->customertype_id)->first()?->condition;
        $this->condition_id = $application->id;
        $this->condition_for = trim($application->customerprofession?->customer?->name.' '.$application->customerprofession?->customer?->surname).' - '.$application->customerprofession?->profession?->name;
        $this->condition_standard = (string) $standard;
        $this->condition_text = $application->conditiontext;
        $this->conditionmodal = true;
    }

    public function savecondition()
    {
        if (! auth()->user()?->can('councilrelease.approve')) {
            $this->error('Only the Council can change the condition.');

            return;
        }
        $this->validate(['condition_text' => 'nullable|string|max:1000']);
        $application = Customerapplication::where('status', 'APPROVED')->find($this->condition_id);
        if (! $application) {
            $this->error('This certificate was not found.');

            return;
        }
        $text = trim((string) $this->condition_text);
        // Writing the standard condition again just removes the correction
        $application->update(['condition_override' => ($text === '' || $text === trim($this->condition_standard)) ? null : $text]);
        $this->conditionmodal = false;
        $this->success('Condition saved. Use View to check the certificate.');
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
