<?php

namespace App\Livewire\Admin\Components;

use App\Interfaces\icustomerprofessionInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Mary\Traits\Toast;

class Personaldetails extends Component
{
    use \App\Livewire\Concerns\GeneratesRegnumbers;

    /** Only this customer's professions can be given a number from their profile. */
    protected function generatable(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Models\Customerprofession::where('customer_id', $this->customer->id);
    }

    use Toast;

    public $customer;

    public bool $namemodal = false;

    public $edit_name;

    public $edit_surname;

    public bool $regnumbermodal = false;

    public $regnumber_profession_id;

    public $regnumber_profession_name = '';

    public $edit_regnumber;

    public $edit_profession_id;

    public $edit_registertype_id;

    public $edit_registrationdate;

    /** Open the correction window for one profession's registration number. */
    public function openregnumber($customerprofession_id)
    {
        if (! Auth::user()->can('customers.modify')) {
            $this->error('You do not have permission to change registration numbers.');

            return;
        }
        $profession = $this->customer->customerprofessions()->with('profession', 'registration')->find($customerprofession_id);
        if (! $profession) {
            $this->error('Profession not found for this customer.');

            return;
        }
        $this->resetValidation();
        $this->regnumber_profession_id = $profession->id;
        $this->regnumber_profession_name = $profession->profession->name ?? '';
        $this->edit_regnumber = $profession->registrationnumber;
        $this->edit_profession_id = $profession->profession_id;
        $this->edit_registertype_id = $profession->registertype_id;
        $this->edit_registrationdate = $profession->registration?->registrationdate?->format('Y-m-d');
        $this->regnumbermodal = true;
    }

    /** Correct a profession's register, profession, registration number and registration date. */
    public function saveregnumber(icustomerprofessionInterface $professions)
    {
        if (! Auth::user()->can('customers.modify') || ! $this->customer->customerprofessions()->whereKey($this->regnumber_profession_id)->exists()) {
            $this->error('You cannot change these details.');

            return;
        }
        $this->validate([
            'edit_profession_id' => 'required|exists:professions,id',
            'edit_registertype_id' => 'required|exists:registertypes,id',
            'edit_regnumber' => 'nullable|string|max:100',
            'edit_registrationdate' => 'nullable|date',
        ], [
            'edit_profession_id.required' => 'Please choose the profession.',
            'edit_registertype_id.required' => 'Please choose the register.',
        ]);

        $profession = $this->customer->customerprofessions()->with('registration')->find($this->regnumber_profession_id);
        $newnumber = trim((string) $this->edit_regnumber);

        // The number first: it is the one change that can be refused (already used by someone else)
        if ($newnumber !== '' && $newnumber !== (string) $profession->registrationnumber) {
            $response = $professions->updateregnumber($profession->id, $newnumber);
            if ($response['status'] !== 'success') {
                $this->addError('edit_regnumber', $response['message']);

                return;
            }
        }

        $changes = ['registertype_id' => $this->edit_registertype_id];
        if ((int) $this->edit_profession_id !== (int) $profession->profession_id) {
            $changes['profession_id'] = $this->edit_profession_id;
            // The tier belongs to the profession: keep it only if the new profession offers it
            $offered = \App\Models\ProfessionTire::where('profession_id', $this->edit_profession_id)->pluck('tire_id');
            if (! $offered->contains($profession->tire_id)) {
                $changes['tire_id'] = $offered->first();
            }
        }
        $profession->update($changes);

        if ($this->edit_registrationdate && $profession->registration) {
            $profession->registration->update(['registrationdate' => $this->edit_registrationdate]);
        }

        Log::info('Registration details corrected', ['customer_id' => $this->customer->id, 'customerprofession_id' => $profession->id, 'by' => Auth::id(), 'changes' => $changes]);

        $this->customer->refresh();
        $this->regnumbermodal = false;
        $this->success('Registration details saved.');
    }

    public function render()
    {
        return view('livewire.admin.components.personaldetails', [
            'allprofessions' => \App\Models\Profession::orderBy('name')->get(['id', 'name']),
            'allregistertypes' => \App\Models\Registertype::orderBy('name')->get(['id', 'name']),
        ]);
    }
    public function mount($customer)
    {
        $this->customer = $customer;
    }

    public function openname()
    {
        if (! Auth::user()->can('customers.modify')) {
            $this->error('You do not have permission to edit customers.');

            return;
        }
        $this->resetValidation();
        $this->edit_name = $this->customer->name;
        $this->edit_surname = $this->customer->surname;
        $this->namemodal = true;
    }

    /**
     * Correct a customer's name/surname directly (e.g. a spelling error),
     * without having to re-validate the rest of the profile. The previous
     * name field is left alone because this is a correction, not a name change.
     */
    public function savename()
    {
        if (! Auth::user()->can('customers.modify')) {
            $this->error('You do not have permission to edit customers.');

            return;
        }

        $this->validate([
            'edit_name' => 'required|string|max:255',
            'edit_surname' => 'required|string|max:255',
        ]);

        $name = trim($this->edit_name);
        $surname = trim($this->edit_surname);
        $old = $this->customer->name.' '.$this->customer->surname;

        $this->customer->forceFill(['name' => $name, 'surname' => $surname])->save();

        // Keep the login account's display name in step.
        $user = $this->customer->customeruser?->user;
        if ($user) {
            $user->forceFill(['name' => $name, 'surname' => $surname])->save();
        }

        Log::info('Customer name corrected', [
            'customer_id' => $this->customer->id,
            'from' => $old,
            'to' => $name.' '.$surname,
            'by' => Auth::id(),
        ]);

        $this->customer->refresh();
        $this->success('Name updated');
        $this->namemodal = false;
        $this->dispatch('$refresh');
    }

}
