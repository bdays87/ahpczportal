<?php

namespace App\Livewire\Admin;

use App\Models\Otherservice;
use App\Models\Profession;
use App\Models\SageItemCode;
use App\Services\SageItems;
use Livewire\Component;
use Mary\Traits\Toast;

/** Finance sets which Sage item each kind of fee is invoiced under. */
class Sageitemcodes extends Component
{
    use Toast;

    /** Code and tax code being edited, by row key. */
    public array $edit = [];

    public $overrideKind = 'renewal';

    public $overrideProfession = null;

    public $overrideCode = '';

    public $overrideTax = '';

    public $breadcrumbs = [];

    public function mount()
    {
        abort_unless(self::allowed(), 403);
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'icon' => 'o-home', 'link' => route('dashboard')],
            ['label' => 'Sage items'],
        ];
        $this->load();
    }

    public static function allowed(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('finance.access') || $user->can('datamanagement.modify'));
    }

    private function key(string $kind, ?int $service = null): string
    {
        return $kind.'|'.($service ?: '');
    }

    private function load(): void
    {
        $this->edit = [];
        foreach (SageItemCode::whereNull('profession_id')->get() as $row) {
            $this->edit[$this->key($row->kind, $row->otherservice_id)] = ['code' => $row->item_code, 'tax' => (string) $row->tax_code];
        }
    }

    private function clean(?string $value, int $max): string
    {
        return mb_substr(trim((string) $value), 0, $max);
    }

    /** Save the code for a fee type (or service); an empty code removes it. */
    public function save(string $kind, ?int $service = null)
    {
        abort_unless(self::allowed(), 403);
        abort_unless(isset(SageItems::KINDS[$kind]) || $kind === 'service', 404);

        $key = $this->key($kind, $service);
        $code = $this->clean($this->edit[$key]['code'] ?? '', 60);
        $tax = $this->clean($this->edit[$key]['tax'] ?? '', 20);
        $where = ['kind' => $kind, 'profession_id' => null, 'otherservice_id' => $service];

        if ($code === '') {
            SageItemCode::where($where)->delete();
            $this->success('Removed.');

            return;
        }
        SageItemCode::updateOrCreate($where, ['item_code' => $code, 'tax_code' => $tax ?: null]);
        $this->success('Saved. New invoices use this code.');
    }

    public function addOverride()
    {
        abort_unless(self::allowed(), 403);
        $this->validate([
            'overrideKind' => 'required|in:'.implode(',', SageItems::BY_PROFESSION),
            'overrideProfession' => 'required|exists:professions,id',
            'overrideCode' => 'required|string|max:60',
            'overrideTax' => 'nullable|string|max:20',
        ], ['overrideProfession.required' => 'Choose the profession.', 'overrideCode.required' => 'Type the Sage item code.']);

        SageItemCode::updateOrCreate(
            ['kind' => $this->overrideKind, 'profession_id' => (int) $this->overrideProfession, 'otherservice_id' => null],
            ['item_code' => $this->clean($this->overrideCode, 60), 'tax_code' => $this->clean($this->overrideTax, 20) ?: null]);
        $this->reset(['overrideProfession', 'overrideCode', 'overrideTax']);
        $this->success('Saved.');
    }

    public function removeOverride($id)
    {
        abort_unless(self::allowed(), 403);
        SageItemCode::whereKey($id)->whereNotNull('profession_id')->delete();
        $this->success('Removed.');
    }

    public function render()
    {
        abort_unless(self::allowed(), 403);

        return view('livewire.admin.sageitemcodes', [
            'kinds' => SageItems::KINDS,
            'services' => Otherservice::orderBy('name')->get(['id', 'name']),
            'overrides' => SageItemCode::with('profession')->whereNotNull('profession_id')->orderBy('kind')->orderBy('profession_id')->get(),
            'professions' => Profession::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
