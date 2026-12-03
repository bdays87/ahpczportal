@php
    $account = auth()->user();
    $initials = strtoupper(mb_substr((string) $account->name, 0, 1).mb_substr((string) $account->surname, 0, 1));
    $items = [
        ['dashboard', 'Dashboard', 'o-home'],
        ['mystatements.index', 'Statements', 'o-document-currency-dollar'],
        ['myonlinepayments.index', 'Online payments', 'o-credit-card'],
        ['mymanualpayments.index', 'Manual payments', 'o-banknotes'],
        ['customer.activities', 'My activities', 'o-academic-cap'],
        ['voting.elections', 'Elections and voting', 'o-hand-raised'],
        ['customer.journals', 'Journals', 'o-book-open'],
        ['customer.newsletters', 'Newsletters', 'o-newspaper'],
        ['customer.resources.index', 'Resources', 'o-folder-open'],
        ['mysignins.index', 'My sign-ins', 'o-finger-print'],
        ['customer.profile-settings', 'Profile settings', 'o-cog-6-tooth'],
    ];
@endphp
<div>
    <div class="flex justify-center items-center bg-white py-5 border-b border-base-300">
        <img src="{{ asset(config('app.logo')) }}" alt="{{ config('app.name') }}" class="w-20 h-20 lg:w-24 lg:h-24 object-contain">
    </div>

    <div class="flex items-center gap-3 px-4 py-4 border-b border-base-300">
        <div class="w-10 h-10 rounded-full bg-primary/10 text-primary font-bold flex items-center justify-center shrink-0">{{ $initials ?: '?' }}</div>
        <div class="min-w-0">
            <div class="text-xs uppercase tracking-wide opacity-60">Welcome back</div>
            <div class="text-sm font-bold truncate">{{ $account->name }} {{ $account->surname }}</div>
        </div>
    </div>

    <x-menu activate-by-route active-class="bg-primary/10 text-primary font-semibold" class="px-2 py-3">
        @foreach($items as [$route, $title, $icon])
            <x-menu-item :title="$title" :icon="$icon" :link="route($route)" class="rounded-lg mb-1" />
        @endforeach
    </x-menu>
</div>