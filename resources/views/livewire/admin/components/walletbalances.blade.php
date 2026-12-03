<div>
    @if($customer)
    <div class="grid grid-cols-2 gap-3 mt-2 mb-2">
    @foreach ($balances as $balance)

     <div class="p-3 rounded-box border border-base-300 bg-base-100 text-center">
        <div class="text-xs sm:text-sm opacity-60">{{ $balance['currency'] }} wallet</div>
       <div class="text-xl sm:text-2xl font-bold">{{ number_format($balance['balance'], 2) }}</div>
       @if(config('generalutils.wallet_topup'))
       @if(auth()->user()->accounttype_id == 1)
       <div><x-button label="Topup" icon="o-arrow-right" class="btn btn-xs btn-primary btn-outline" wire:click="opentopup({{ $balance['currency_id'] }})" /></div>
       @endif
       @if(config('generalutils.ispaynowactive'))
           <div><x-button label="Topup" icon="o-arrow-right" class="btn btn-xs btn-primary btn-outline" wire:click="opentopup({{ $balance['currency_id'] }})" /></div>
        @endif
       @endif
    </div>
    @endforeach
    </div>
    @endif

    <x-modal title="Topup {{ $currency }} wallet" separator wire:model="topupmodal">
        @if($errormessage)
        <x-alert class="alert-error mt-3" title="Error" :description="$errormessage" />
        @endif
        <x-form wire:submit="processtopup">
            <x-input label="Amount" type="number"  prefix="{{ $currency }}" min="1" wire:model="amount" />
            @if(auth()->user()->accounttype_id == 1)
            <x-select label="SelectMode" wire:model="mode" :options="[['id'=>'PAYNOW', 'name'=>'Paynow'], ['id'=>'CASH', 'name'=>'Cash'], ['id'=>'SWIPE', 'name'=>'Swipe']]" option-label="name" option-value="id" placeholder="Select" />
            @else
            <x-select label="SelectMode" wire:model="mode" :options="[['id'=>'PAYNOW', 'name'=>'Paynow']]" option-label="name" option-value="id" placeholder="Select" />
            @endif
                <x-button label="Process Topup" icon="o-arrow-right" class="btn btn-primary " type="submit" spinner="processtopup" />
        </x-form>
    </x-modal>
</div>
