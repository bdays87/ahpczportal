<?php

namespace App\Livewire\Admin;

use App\Models\Otherservice;
use App\Models\Profession;
use App\Models\SageCashAccount;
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

    // Cash account for receipts
    public $cashCurrency = '';

    public $cashMethod = '';

    public $cashAccount = '';

    public $cashBank = '';

    // Sage's own list, pasted from its CashbookAccounts answer
    public $cashbookPaste = '';

    public $cashCode = 'PM';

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

    public static function allowed(string $ability = 'access'): bool
    {
        return (bool) auth()->user()?->can('sageitems.'.$ability);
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
        abort_unless(self::allowed('modify'), 403);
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
        abort_unless(self::allowed('modify'), 403);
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
        abort_unless(self::allowed('modify'), 403);
        SageItemCode::whereKey($id)->whereNotNull('profession_id')->delete();
        $this->success('Removed.');
    }

    public function addCash()
    {
        abort_unless(self::allowed('modify'), 403);
        $this->validate([
            'cashAccount' => 'required|string|max:60',
            'cashCode' => 'required|string|max:20',
        ], ['cashAccount.required' => 'Type the Sage cash account code.', 'cashCode.required' => 'Type the receipt transaction code (usually PM).']);

        $bankId = (int) $this->cashBank ?: null;
        // When Sage's list is loaded, only an account from that list can be saved: a typing slip would make the receipt fail in Sage
        $list = \Illuminate\Support\Facades\Cache::get('sage.cashbook');
        if (! empty($list['accounts']) && ! collect($list['accounts'])->contains('code', trim((string) $this->cashAccount))) {
            $this->addError('cashAccount', 'Choose an account from the list.');

            return;
        }

        SageCashAccount::updateOrCreate(
            ['currency' => strtoupper(trim((string) $this->cashCurrency)) ?: null, 'bank_id' => $bankId,
                // A row for a bank is always about bank money
                'method' => $bankId ? 'BANK' : (strtoupper(trim((string) $this->cashMethod)) ?: null)],
            ['account_code' => $this->clean($this->cashAccount, 60), 'transaction_code' => strtoupper($this->clean($this->cashCode, 20))]);
        $this->reset(['cashAccount']);
        $this->cashCode = 'PM';
        $this->success('Saved. Receipts waiting for this account will go to Sage within about a minute.');
    }

    /** Takes the answer of Sage's GET /api/CashbookAccounts, so account codes are chosen and never typed. */
    public function importCashbook()
    {
        abort_unless(self::allowed('modify'), 403);

        $data = json_decode(trim((string) $this->cashbookPaste), true);
        if (! is_array($data) || empty($data['accounts'])) {
            $this->error('That is not Sage\'s list. Paste the whole answer of GET /api/CashbookAccounts, starting with { "accounts": [ ...');

            return;
        }

        [$accounts, $codes] = SageCashAccount::storeCashbook($data);
        $this->cashbookPaste = '';
        $this->success($accounts.' cashbook accounts and '.$codes.' receipt codes loaded. Pick them in the list below.');
    }

    public function removeCash($id)
    {
        abort_unless(self::allowed('modify'), 403);
        SageCashAccount::whereKey($id)->delete();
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
            'cashAccounts' => SageCashAccount::with('bank')->orderBy('bank_id')->orderBy('currency')->orderBy('method')->get(),
            'banks' => \App\Models\Bank::orderBy('name')->get(['id', 'name']),
            'cashbook' => \Illuminate\Support\Facades\Cache::get('sage.cashbook'),
            'currencies' => \App\Models\Currency::orderBy('name')->pluck('name')->map(fn ($n) => strtoupper($n))->unique()->values(),
            'methods' => collect(['BANK', 'PAYNOW', 'CASH', 'MANUAL'])
                ->merge(\App\Models\Suspense::query()->distinct()->pluck('source')->map(fn ($m) => strtoupper((string) $m)))
                ->filter()->unique()->values(),
        ]);
    }
}
