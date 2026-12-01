<?php

namespace App\Livewire\Admin\Components;

use App\Services\FinanceDocuments;
use Livewire\Component;

class Customerstatements extends Component
{
    public $customer;

    public $from;

    public $to;

    public function mount($customer)
    {
        $this->customer = $customer;
        $this->from = now()->startOfYear()->format('Y-m-d');
        $this->to = now()->format('Y-m-d');
    }

    public function render()
    {
        return view('livewire.admin.components.customerstatements', [
            'statement' => app(FinanceDocuments::class)->statement($this->customer, $this->from, $this->to),
            'allowed' => app(FinanceDocuments::class)->canViewCustomer(auth()->user(), $this->customer->id),
        ]);
    }
}
