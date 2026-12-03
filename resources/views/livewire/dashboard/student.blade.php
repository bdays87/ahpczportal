@php
    $links = [
        ['mystatements.index', 'Statements', 'o-document-currency-dollar'],
        ['myonlinepayments.index', 'Online payments', 'o-credit-card'],
        ['mymanualpayments.index', 'Manual payments', 'o-banknotes'],
        ['customer.journals', 'Journals', 'o-book-open'],
        ['customer.newsletters', 'Newsletters', 'o-newspaper'],
        ['customer.resources.index', 'Resources', 'o-folder-open'],
    ];
@endphp
<div class="pb-6">
    <livewire:components.header/>
    <livewire:components.checkcustomer/>

    <nav class="grid grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3 mt-5" aria-label="Shortcuts">
        @foreach($links as [$route, $name, $icon])
            <a href="{{ route($route) }}" wire:navigate wire:key="link-{{ $route }}"
                class="rounded-box border border-base-300 bg-base-100 p-2 sm:p-3 flex flex-col items-center gap-1 text-center transition hover:-translate-y-0.5 hover:shadow-md hover:border-primary">
                <x-icon :name="$icon" class="w-6 h-6 text-primary" />
                <span class="text-[11px] sm:text-xs font-medium leading-tight">{{ $name }}</span>
            </a>
        @endforeach
    </nav>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mt-5">
        <div class="xl:col-span-2 min-w-0 space-y-5">
            <div class="rounded-box border border-base-300 bg-base-100 p-3 sm:p-5">
                <livewire:myprofessions/>
            </div>
            @if(auth()->user()->customer)
                <div class="rounded-box border border-base-300 bg-base-100 p-3 sm:p-5">
                    <livewire:admin.components.contactdetails :customer="auth()->user()->customer->customer" />
                </div>
            @endif
        </div>
        <aside class="space-y-5 min-w-0">
            <livewire:components.latestjournals />
            <livewire:components.latestnewsletters />
        </aside>
    </div>
</div>