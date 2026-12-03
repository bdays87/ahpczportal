<?php

namespace App\Livewire\Admin;

use App\Interfaces\ibanktransactionInterface;
use App\Interfaces\invoiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use App\Interfaces\iexchangerateInterface;
use App\Interfaces\isuspenseInterface;
use App\Models\Bankaccount;
use App\Models\Banktransaction;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Mary\Traits\Toast;

class Invoices extends Component
{
    use Toast;
    public $status="AWAITING";
    protected $invoicerepo;
    protected $banktransactionrepo;
    public $breadcrumbs=[];
    public $invoice;
    public $modal=false;
    public $documentmodal=false;
    public $documenturl;
    public $search;
    public $banktransactionmodal=false;
    public $banktransactions;
    public $proofofpayment_id;
    public $selectedTab="document";
    public $confirm_account_id;
    public $confirm_reference;
    public $confirm_date;
    public $confirm_amount;
    protected $suspenserepo;
    protected $exchangeraterepo;
    public function boot(invoiceInterface $invoicerepo,ibanktransactionInterface $banktransactionrepo,isuspenseInterface $suspenserepo,iexchangerateInterface $exchangeraterepo)
    {
        $this->suspenserepo = $suspenserepo;
        $this->exchangeraterepo = $exchangeraterepo;
        $this->invoicerepo = $invoicerepo;
        $this->banktransactionrepo = $banktransactionrepo;
        $this->breadcrumbs = [
            [
                'label' => 'Dashboard',
                'icon' => 'o-home',
                'link' => route('dashboard'),
            ],
            [
                'label' => 'Invoices'
            ],
        ];
    }
    public function mount()
    {
        $this->banktransactions = new Collection();
    }
    public function getinvoices()
    {
        return $this->invoicerepo->getinvoices($this->status);
    }
    public function UpdatedSearch(){
        $this->getbanktransactions();
    }
    public function getbanktransactions()
    {
        $this->banktransactions = $this->banktransactionrepo->search($this->search);
    }
    public function headers():array{
        return [
            ['key'=>'customer','label'=>'Customer'],
            ['key'=>'description','label'=>'Description'],
            ['key'=>'amount','label'=>'Amount'],
            ['key'=>'status','label'=>'Status'],
            ['key'=>'action','label'=>'']
        ];
    }
    public function viewinvoice($id)
    {
        $this->invoice = $this->invoicerepo->getinvoice($id);
        $this->confirm_account_id = null;
        $this->confirm_reference = null;
        $this->confirm_date = now()->format('Y-m-d');
        $this->confirm_amount = round((float) $this->invoicerepo->getinvoicebalance($id, $this->invoice->currency_id), 2);
        $this->modal = true;
    }

    /** Bank accounts in the invoice's currency */
    public function confirmaccounts()
    {
        if (! $this->invoice) {
            return collect();
        }

        return Bankaccount::with('bank')->where('currency_id', $this->invoice->currency_id)->get()
            ->map(fn ($a) => ['id' => $a->id, 'name' => trim(($a->bank?->name ?? 'Bank').' - '.$a->account_number)])->values();
    }

    /** Money already on the imported bank statement that looks like this payment: same amount, or this invoice / registration number in the narrative. */
    public function suggestions()
    {
        if (! $this->invoice || $this->invoice->status === 'PAID') {
            return collect();
        }
        $invoice = $this->invoice;
        $balance = round((float) $this->invoicerepo->getinvoicebalance($invoice->id, $invoice->currency_id), 2);
        $codes = $invoice->customer?->customerprofessions?->pluck('registrationnumber')->filter()->all() ?? [];

        return Banktransaction::with('bank','currency')->where('status', 'PENDING')->where('currency_id', $invoice->currency_id)
            ->orderByDesc('id')->limit(400)->get()
            ->filter(function ($t) use ($balance, $invoice, $codes) {
                $text = strtolower($t->description.' '.$t->statement_reference.' '.$t->source_reference);
                $byAmount = abs((float) $t->amount - $balance) < 0.005;
                $byText = str_contains($text, strtolower($invoice->invoice_number)) || collect($codes)->contains(fn ($c) => strlen($c) >= 5 && str_contains($text, strtolower($c)));

                return $byAmount || $byText;
            })->take(8)->values();
    }

    /** Pay the invoice from a line already on the bank statement */
    public function settlewithtransaction($id)
    {
        abort_unless(auth()->user()->can('invoices.receipt'), 403);
        $txn = Banktransaction::find($id);
        if (! $txn || $txn->status !== 'PENDING') {
            $this->error('That bank line is no longer available.');

            return;
        }
        $this->settleinvoicefrom($txn);
    }

    /** One step: record the bank payment from the proof of payment, credit the wallet and settle the invoice */
    public function confirmpayment()
    {
        abort_unless(auth()->user()->can('invoices.receipt'), 403);
        $this->validate(['confirm_account_id' => 'required', 'confirm_reference' => 'required|string|max:100', 'confirm_date' => 'required|date', 'confirm_amount' => 'required|numeric|gt:0']);
        $account = Bankaccount::where('currency_id', $this->invoice->currency_id)->find($this->confirm_account_id);
        if (! $account) {
            $this->error('Choose a bank account in the invoice currency.');

            return;
        }
        if (Banktransaction::where('bank_id', $account->bank_id)->where('statement_reference', trim($this->confirm_reference))->exists()) {
            $this->error('A bank transaction with that reference already exists. Use it from the list above instead of entering it again.');

            return;
        }
        $txn = Banktransaction::create([
            'currency_id' => $account->currency_id, 'bank_id' => $account->bank_id, 'customer_id' => $this->invoice->customer_id,
            'statement_reference' => trim($this->confirm_reference), 'account_number' => $account->account_number,
            'source_reference' => $this->invoice->invoice_number, 'description' => 'Proof of payment: '.$this->invoice->description,
            'transaction_date' => $this->confirm_date, 'amount' => $this->confirm_amount, 'status' => 'PENDING',
        ]);
        $this->settleinvoicefrom($txn);
    }

    private function settleinvoicefrom(Banktransaction $txn): void
    {
        $invoice = Invoice::findOrFail($this->invoice->id);
        if ($invoice->status === 'PAID') {
            $this->error('This invoice is already paid.');

            return;
        }
        $rate = $this->exchangeraterepo->getlatestrate($invoice->currency_id);
        if (! $rate) {
            $this->error('No exchange rate is set for '.$invoice->currency->name.'.');

            return;
        }
        try {
            DB::transaction(function () use ($txn, $invoice, $rate) {
                $balance = round((float) $this->invoicerepo->getinvoicebalance($invoice->id, $invoice->currency_id), 2);
                $paid = min((float) $txn->amount, $balance);
                $txn->update(['status' => 'CLAIMED', 'customer_id' => $invoice->customer_id, 'proofofpayment_id' => $invoice->proofofpayment()->value('id')]);
                $suspense = $this->suspenserepo->createSuspense([
                    'customer_id' => $invoice->customer_id, 'currency_id' => $invoice->currency_id, 'amount' => $txn->amount, 'source' => 'bank',
                    'uuid' => Str::uuid()->toString(), 'source_id' => $txn->id, 'status' => 'PENDING', 'createdby' => auth()->id(),
                ]);
                if (($suspense['status'] ?? '') != 'success') {
                    throw new \Exception($suspense['message'] ?? 'could not credit the wallet');
                }
                $response = $this->invoicerepo->settleinvoice(['invoice_id' => $invoice->id, 'amount' => $paid, 'currency_id' => $invoice->currency_id, 'customer_id' => $invoice->customer_id, 'exchangerate_id' => $rate->id]);
                if (($response['status'] ?? '') != 'success' || $invoice->fresh()->status != 'PAID') {
                    throw new \Exception($response['message'] ?? 'the invoice was not settled. The amount may be less than the invoice.');
                }
            });
        } catch (\Throwable $e) {
            if ($txn->exists && $txn->wasRecentlyCreated) {
                Banktransaction::whereKey($txn->id)->where('status', 'PENDING')->delete();
            }
            $this->error($e->getMessage());

            return;
        }
        $this->success('Payment confirmed and the invoice is paid.');
        $this->invoice = $this->invoicerepo->getinvoice($invoice->id);
    }

    public function viewdocument($id)
    {
        $document = $this->invoice->proofofpayment()->where('id',$id)->first();
        $this->documenturl = Storage::url($document->file);
        $this->documentmodal = true;
    }
   
    public function banktransactionheaders():array{
        return [
            ['key'=>'statement_reference','label'=>'StaRef'],
            ['key'=>'bank.name','label'=>'Bank'],
            ['key'=>'description','label'=>'Desc'],
            ['key'=>'transaction_date','label'=>'TxnDate'],
            ['key'=>'amount','label'=>'Amt'],
            ['key'=>'status','label'=>'Status'],
            ['key'=>'action','label'=>'']
        ];
    }
    public function claimbanktransaction($id){
        $response = $this->banktransactionrepo->claim($id,$this->proofofpayment_id,$this->invoice->customer_id);
        if($response['status']=='success'){
            $this->success($response['message']);
            $this->documentmodal = false;
        }else{
            $this->error($response['message']);
        }
    }
    public function render()
    {
        return view('livewire.admin.invoices',['confirmaccounts'=>$this->confirmaccounts(),'suggestions'=>$this->suggestions(),'invoices'=>$this->getinvoices(),'headers'=>$this->headers(),'banktransactionheaders'=>$this->banktransactionheaders()]);
    }
}
