<?php

namespace App\Livewire\Admin;

use App\Support\Export\Datasets;
use App\Support\Export\Importer;
use Livewire\Component;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/** One place to export every list and import the setup lists. */
class Dataexchange extends Component
{
    use Toast, WithFileUploads;

    public $search = '';

    public $importkey = null;

    public bool $importmodal = false;

    public $file;

    public $result = null;

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(auth()->user()->can('dataexchange.access'), 403);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Import and export'],
        ];
    }

    private function importable(?string $key): array
    {
        abort_unless(auth()->user()->can('dataexchange.modify'), 403);
        $dataset = Datasets::all()[$key] ?? abort(404);
        abort_unless(isset($dataset['model']) && Datasets::allowed($dataset), 403);

        return $dataset;
    }

    public function openimport(string $key)
    {
        $this->importable($key);
        $this->reset(['file', 'result']);
        $this->importkey = $key;
        $this->importmodal = true;
    }

    public function import()
    {
        $dataset = $this->importable($this->importkey);
        $this->validate(['file' => 'required|file|max:10240|extensions:xlsx,xls,csv,txt']);

        try {
            $this->result = Importer::run($dataset, $this->file->getRealPath(), $this->file->getClientOriginalExtension());
        } catch (\Throwable $e) {
            report($e);
            $this->error('The file could not be read.');

            return;
        }
        $this->reset('file');
        $this->success("{$this->result['created']} added, {$this->result['updated']} updated.");
    }

    public function render()
    {
        $term = strtolower(trim($this->search));

        return view('livewire.admin.dataexchange', [
            'datasets' => array_filter(Datasets::visible(), fn ($d) => $term === '' || str_contains(strtolower($d['title']), $term)),
        ]);
    }
}
