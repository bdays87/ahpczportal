<?php

namespace App\Livewire\Admin;

use App\Models\Notice;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/** Post the notices everyone sees on the landing page. */
class Notices extends Component
{
    use Toast, WithFileUploads;

    public ?int $id = null;

    public $title = '';

    public $message = '';

    public $expires_on;

    public bool $is_active = true;

    public $image;

    public bool $modal = false;

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(auth()->user()?->can('notices.access'), 403);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Website notices'],
        ];
    }

    private function authorizeModify(): void
    {
        abort_unless(auth()->user()?->can('notices.modify'), 403);
    }

    public function add()
    {
        $this->authorizeModify();
        $this->reset(['id', 'title', 'message', 'is_active', 'image']);
        $this->resetValidation();
        // The next 3 January, when this year's notices lapse
        $end = today()->setDate(today()->year, 1, 3);
        $this->expires_on = ($end->lt(today()) ? $end->addYear() : $end)->toDateString();
        $this->modal = true;
    }

    public function edit(int $id)
    {
        $this->authorizeModify();
        $notice = Notice::findOrFail($id);
        $this->reset('image');
        $this->resetValidation();
        $this->id = $notice->id;
        $this->title = $notice->title;
        $this->message = (string) $notice->message;
        $this->expires_on = $notice->expires_on?->toDateString();
        $this->is_active = $notice->is_active;
        $this->modal = true;
    }

    public function save()
    {
        $this->authorizeModify();
        $data = $this->validate([
            'title' => 'required|string|max:150',
            'message' => 'nullable|string|max:2000',
            'expires_on' => 'required|date|after_or_equal:today',
            'is_active' => 'boolean',
            'image' => ($this->id ? 'nullable' : 'required').'|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        unset($data['image']);

        $notice = $this->id ? Notice::findOrFail($this->id) : new Notice;
        $old = $notice->image_path;
        if ($this->image) {
            $data['image_path'] = $this->image->store('notices', 'public');
        }
        $notice->fill($data)->save();
        if ($this->image && $old) {
            Storage::disk('public')->delete($old);
        }

        $this->reset(['id', 'image', 'modal']);
        $this->success('Notice saved.');
    }

    public function delete(int $id)
    {
        $this->authorizeModify();
        $notice = Notice::findOrFail($id);
        Storage::disk('public')->delete($notice->image_path);
        $notice->delete();
        $this->success('Notice removed.');
    }

    public function render()
    {
        return view('livewire.admin.notices', ['notices' => Notice::latest('id')->get()]);
    }
}
