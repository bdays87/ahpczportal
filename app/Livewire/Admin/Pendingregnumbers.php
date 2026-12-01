<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\GeneratesRegnumbers;
use App\Models\Customerprofession;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/** Approved practitioners who do not have a registration number yet. */
class Pendingregnumbers extends Component
{
    use GeneratesRegnumbers, Toast, WithPagination;

    public $search = '';

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(self::maylist(), 403);

        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Registration numbers'],
        ];
    }

    public static function maylist(): bool
    {
        return self::maygenerate() || (bool) auth()->user()?->can('registrations.access');
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function render()
    {
        abort_unless(self::maylist(), 403);
        $term = trim((string) $this->search);

        $rows = Customerprofession::awaitingNumber()
            ->with('customer', 'profession', 'customertype', 'registration')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('customer', fn ($c) => $c->where('regnumber', 'like', "%{$term}%")->orWhereRaw("CONCAT_WS(' ', name, surname) like ?", ["%{$term}%"]))
                ->orWhereHas('profession', fn ($p) => $p->where('name', 'like', "%{$term}%"))))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(25);

        return view('livewire.admin.pendingregnumbers', ['rows' => $rows]);
    }
}
