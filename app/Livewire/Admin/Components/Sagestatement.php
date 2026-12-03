<?php

namespace App\Livewire\Admin\Components;

use App\Http\Middleware\VerifySageConnectorApiKey;
use App\Services\FinanceDocuments;
use App\Services\SageStatements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;
use Mary\Traits\Toast;

/** The customer's statement as it stands in Sage. */
class Sagestatement extends Component
{
    use Toast;

    public $customer;

    public $from;

    public $to;

    public function mount($customer, SageStatements $sage, FinanceDocuments $documents)
    {
        $this->customer = $customer;
        $this->from = now()->startOfYear()->format('Y-m-d');
        $this->to = now()->format('Y-m-d');

        // Nothing held yet: ask Sage straight away so staff do not have to
        if ($documents->canViewCustomer(auth()->user(), $customer->id) && $sage->accounts($customer)->isEmpty()) {
            $sage->request($customer, $this->from, $this->to);
        }
    }

    public function refreshFromSage(SageStatements $sage, FinanceDocuments $documents)
    {
        abort_unless($documents->canViewCustomer(auth()->user(), $this->customer->id), 403);

        $this->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        if ($sage->request($this->customer, $this->from, $this->to) === 0) {
            $this->warning('This customer has no registration number yet, so there is no account statement to read.');

            return;
        }

        $this->success('Refreshing your financial statement. It will appear here shortly.');
    }

    public function render()
    {
        $sage = app(SageStatements::class);
        $allowed = app(FinanceDocuments::class)->canViewCustomer(auth()->user(), $this->customer->id);
        $accounts = $allowed ? $sage->accounts($this->customer) : collect();
        $seen = Cache::get(VerifySageConnectorApiKey::HEARTBEAT);

        return view('livewire.admin.components.sagestatement', [
            'allowed' => $allowed,
            'accounts' => $accounts,
            'hasCodes' => $sage->codes($this->customer)->isNotEmpty(),
            'waiting' => $accounts->contains(fn ($a) => $a->requested_at !== null),
            'online' => $seen && Carbon::parse($seen['at'])->gt(now()->subMinutes(3)),
            'ready' => $accounts->contains(fn ($a) => $a->transactions_synced_at || $a->as_of_date),
        ]);
    }
}
