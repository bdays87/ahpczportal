<?php

namespace App\Livewire\Admin;

use App\Models\Otherapplicationinstitutionimport;
use Livewire\Component;

/**
 * The machines of one institution (opened from Data management > Institutions).
 */
class Institutionmachines extends Component
{
    public $breadcrumbs = [];

    public $institution;

    public function mount($id)
    {
        abort_unless(auth()->user()?->can('customers.access'), 403);

        $this->institution = Otherapplicationinstitutionimport::findOrFail($id);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Data management', 'link' => route('datamanagement.index')],
            ['label' => 'Machines'],
        ];
    }

    public function render()
    {
        return view('livewire.admin.institutionmachines');
    }
}
