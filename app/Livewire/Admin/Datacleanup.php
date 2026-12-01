<?php

namespace App\Livewire\Admin;

use App\Services\DataCleanup as Cleanup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/** Choose test records, see what removing them would do, remove them, and undo it if needed. */
class Datacleanup extends Component
{
    use Toast, WithPagination;

    public $type = 'banktransactions';

    public $from;

    public $to;

    public $search = '';

    public array $selected = [];

    public bool $modal = false;

    public $reason = '';

    public $confirmation = '';

    public $password = '';

    public bool $sageok = false;

    public $breadcrumbs = [];

    public function mount()
    {
        $this->authorizeCleanup();
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Data cleanup'],
        ];
    }

    private function authorizeCleanup(): void
    {
        abort_unless(auth()->user()?->can('datamanagement.modify'), 403);
    }

    public function updating($name)
    {
        if (in_array($name, ['type', 'from', 'to', 'search'], true)) {
            $this->resetPage();
            // A selection never carries over to a different list
            $this->selected = [];
        }
    }

    public function selectAll(Cleanup $cleanup)
    {
        $this->authorizeCleanup();
        $this->selected = $cleanup->query($this->type, $this->from, $this->to, $this->search)->limit(Cleanup::LIMIT)->pluck('id')->map(fn ($i) => (string) $i)->all();
    }

    public function clearSelection()
    {
        $this->selected = [];
    }

    public function preview()
    {
        $this->authorizeCleanup();
        if (empty($this->selected)) {
            $this->error('Tick the records to remove first.');

            return;
        }
        $this->reset(['reason', 'confirmation', 'password', 'sageok']);
        $this->resetValidation();
        $this->modal = true;
    }

    public function remove(Cleanup $cleanup)
    {
        $this->authorizeCleanup();
        $this->validate([
            'reason' => 'required|string|min:5|max:500',
            'confirmation' => ['required', 'in:DELETE'],
            'password' => 'required',
        ], ['confirmation.in' => 'Type DELETE in capital letters.']);

        if (! Hash::check($this->password, auth()->user()->password)) {
            $this->addError('password', 'That is not your password.');

            return;
        }
        $plan = $cleanup->plan($this->type, $this->selected, auth()->user());
        if ($plan['insage'] && ! $this->sageok) {
            $this->addError('sageok', 'Tick this to confirm you know Sage keeps its copy.');

            return;
        }

        try {
            $batch = $cleanup->delete($this->type, $this->selected, $this->reason, auth()->user());
        } catch (\Throwable $e) {
            report($e);
            $this->error('Nothing was removed: '.$e->getMessage());

            return;
        }

        $this->reset(['selected', 'modal', 'reason', 'confirmation', 'password', 'sageok']);
        $this->success("Removed and kept as removal #{$batch}. You can restore it below.");
    }

    public function restore($batch, Cleanup $cleanup)
    {
        $this->authorizeCleanup();
        try {
            $cleanup->restore((int) $batch, auth()->user());
        } catch (\Throwable $e) {
            report($e);
            $this->error('Nothing was restored: '.$e->getMessage());

            return;
        }
        $this->success("Removal #{$batch} restored.");
    }

    public function render(Cleanup $cleanup)
    {
        $this->authorizeCleanup();

        return view('livewire.admin.datacleanup', [
            'rows' => $cleanup->query($this->type, $this->from, $this->to, $this->search)->paginate(25),
            'plan' => $this->modal && $this->selected ? $cleanup->plan($this->type, $this->selected, auth()->user()) : null,
            'batches' => DB::table('deleted_batches')->orderByDesc('id')->limit(30)->get(['id', 'user_name', 'type', 'reason', 'summary', 'created_at', 'restored_at']),
        ]);
    }
}
