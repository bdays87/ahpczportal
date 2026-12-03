@php
    $account = auth()->user();
    $person = $account->customer?->customer;
    $hour = (int) now(config('tracking.timezone'))->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    // Registration numbers belong to the professions; a number not issued yet is said so
    $numbers = $person ? $person->customerprofessions()->where('status', '!=', 'REJECTED')->pluck('registrationnumber')->filter()->unique()->values() : collect();
@endphp
<div>
    <div class="mt-3 rounded-box border border-base-300 bg-gradient-to-br from-primary/10 via-base-100 to-success/10 p-4 sm:p-6">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
            <div class="flex items-center gap-4 min-w-0">
                @if($person)
                    <livewire:components.profilepicture />
                @endif
                <div class="min-w-0">
                    <div class="text-sm opacity-60">{{ $greeting }}</div>
                    <h1 class="text-2xl sm:text-3xl font-bold truncate">{{ $account->name }} {{ $account->surname }}</h1>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <x-badge :value="$account->accounttype->name" class="badge-primary badge-soft" />
                        @if($numbers->isNotEmpty())
                            <x-badge :value="'Reg. no. '.$numbers->implode(', ')" class="badge-outline" />
                        @elseif($person)
                            <x-badge value="Registration number not issued yet" class="badge-ghost" />
                        @endif
                        @if($person?->regnumber)
                            <x-badge :value="'Customer no. '.$person->regnumber" class="badge-ghost" />
                        @endif
                    </div>
                </div>
            </div>

            @if($person)
                <div class="lg:min-w-[22rem]">
                    <livewire:admin.components.walletbalances :customer="$person"/>
                </div>
            @endif
        </div>
    </div>
</div>