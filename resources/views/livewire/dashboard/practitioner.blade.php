@php
    $links = [
        ['mystatements.index', 'Statements', 'o-document-currency-dollar'],
        ['myonlinepayments.index', 'Online payments', 'o-credit-card'],
        ['mymanualpayments.index', 'Manual payments', 'o-banknotes'],
        ['customer.activities', 'My activities', 'o-academic-cap'],
        ['voting.elections', 'Elections and voting', 'o-hand-raised'],
        ['customer.journals', 'Journals', 'o-book-open'],
        ['customer.newsletters', 'Newsletters', 'o-newspaper'],
        ['customer.resources.index', 'Resources', 'o-folder-open'],
    ];
@endphp
<div class="pb-6">
    <livewire:components.header/>
    <livewire:components.checkcustomer/>

    @if(auth()->user()->customer)
        <nav class="grid grid-cols-4 lg:grid-cols-8 gap-2 sm:gap-3 mt-5" aria-label="Shortcuts">
            @foreach($links as [$route, $name, $icon])
                <a href="{{ route($route) }}" wire:navigate wire:key="link-{{ $route }}"
                    class="rounded-box border border-base-300 bg-base-100 p-2 sm:p-3 flex flex-col items-center gap-1 text-center transition hover:-translate-y-0.5 hover:shadow-md hover:border-primary">
                    <x-icon :name="$icon" class="w-6 h-6 text-primary" />
                    <span class="text-[11px] sm:text-xs font-medium leading-tight">{{ $name }}</span>
                </a>
            @endforeach
        </nav>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mt-5">
            <div class="xl:col-span-2 min-w-0">
                <div class="rounded-box border border-base-300 bg-base-100 p-3 sm:p-5">
                    <x-tabs wire:model="selectedTab" active-class="bg-primary rounded pt-4 pb-2 !text-white" label-class="font-semibold" label-div-class="bg-primary/5 rounded pl-2 pt-2 pb-2">
                        <x-tab name="profession-tab" label="Professions" icon="o-academic-cap">
                            <livewire:myprofessions/>
                        </x-tab>
                        <x-tab name="contact-tab" label="Next of kin" icon="o-users">
                            <livewire:admin.components.contactdetails :customer="auth()->user()->customer->customer" />
                        </x-tab>
                        <x-tab name="employment-tab" label="Employment" icon="o-briefcase">
                            <livewire:admin.components.employmentdetails :customer="auth()->user()->customer->customer" />
                        </x-tab>
                    </x-tabs>
                </div>
            </div>
            <aside class="space-y-5 min-w-0">
                <livewire:components.latestjournals />
                <livewire:components.latestnewsletters />
                <livewire:components.latestresources />
            </aside>
        </div>
    @endif
</div>