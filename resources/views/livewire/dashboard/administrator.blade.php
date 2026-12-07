@php
    $hour = (int) now(config('tracking.timezone'))->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<div class="space-y-5 pb-6">
    {{-- Header --}}
    <div class="mt-3 rounded-box border border-base-300 bg-gradient-to-br from-primary/10 via-base-100 to-success/10 p-4 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
            <div>
                <div class="text-sm opacity-60">{{ now(config('tracking.timezone'))->format('l, d F Y') }}</div>
                <h1 class="text-2xl sm:text-3xl font-bold">{{ $greeting }}, {{ auth()->user()->name }}</h1>
                <p class="text-sm opacity-70 mt-1">Here is what is happening in {{ $selectedYear }}.</p>
            </div>
            <div class="w-full sm:w-44">
                <x-select wire:model.live="selectedYear" label="Year" :options="$applicationSessions" option-label="year" option-value="year" icon="o-calendar" />
            </div>
        </div>
    </div>

    {{-- Work waiting --}}
    @if(count($attention))
        <section>
            <h2 class="font-bold text-lg mb-2">Needs your attention</h2>
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
                @foreach($attention as $item)
                    <a href="{{ route($item['route']) }}" wire:navigate wire:key="att-{{ $item['route'] }}"
                        class="group rounded-box border bg-base-100 p-3 sm:p-4 transition hover:-translate-y-0.5 hover:shadow-md {{ $item['count'] ? 'border-warning' : 'border-base-300' }}">
                        <div class="flex items-start justify-between">
                            <x-icon :name="$item['icon']" class="w-6 h-6 opacity-60" />
                            <span class="text-2xl sm:text-3xl font-bold {{ $item['count'] ? 'text-warning' : 'text-success' }}">{{ number_format($item['count']) }}</span>
                        </div>
                        <div class="mt-2 text-xs sm:text-sm font-medium leading-tight">{{ $item['label'] }}</div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Money --}}
    @if($money !== null)
        <section>
            <div class="flex items-center justify-between mb-2">
                <h2 class="font-bold text-lg">Fees in {{ $selectedYear }}</h2>
                @can('invoices.access')
                    <x-button label="Finance reports" icon="o-arrow-right" class="btn-ghost btn-sm" :link="route('financereports.index')" />
                @endcan
            </div>
            @forelse($money as $currency => $m)
                <div class="rounded-box border border-base-300 bg-base-100 p-4 mb-3" wire:key="money-{{ $currency }}">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div><div class="text-xs opacity-60">Billed ({{ $currency }})</div><div class="text-2xl font-bold">{{ number_format($m['billed'], 2) }}</div><div class="text-xs opacity-60">{{ number_format($m['count']) }} invoices</div></div>
                        <div><div class="text-xs opacity-60">Paid</div><div class="text-2xl font-bold text-success">{{ number_format($m['paid'], 2) }}</div></div>
                        <div><div class="text-xs opacity-60">Not yet paid</div><div class="text-2xl font-bold text-warning">{{ number_format($m['unpaid'], 2) }}</div></div>
                    </div>
                    <progress class="progress progress-success w-full mt-3" value="{{ $m['percent'] }}" max="100"></progress>
                    <div class="text-xs opacity-60">{{ $m['percent'] }}% of billed fees paid</div>
                </div>
            @empty
                <div class="rounded-box border border-base-300 bg-base-100 p-4 opacity-60">No invoices in {{ $selectedYear }}.</div>
            @endforelse
        </section>
    @endif

    {{-- Applications and registrations --}}
    <section class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach(['Applications' => $applicationStats, 'Registrations' => $registrationStats] as $title => $stats)
            <div class="rounded-box border border-base-300 bg-base-100 p-4">
                <div class="flex items-baseline justify-between">
                    <h2 class="font-bold text-lg">{{ $title }}</h2>
                    <span class="text-3xl font-bold text-primary">{{ number_format($stats['total']) }}</span>
                </div>
                <div class="mt-3 space-y-2">
                    @foreach(['approved' => ['Approved', 'progress-success'], 'awaiting' => ['Awaiting review', 'progress-info'], 'pending' => ['Pending', 'progress-warning'], 'rejected' => ['Rejected', 'progress-error']] as $key => [$name, $color])
                        <div class="grid grid-cols-[7.5rem_1fr_3rem] items-center gap-2 text-sm">
                            <span>{{ $name }}</span>
                            <progress class="progress {{ $color }} w-full" value="{{ $stats[$key] ?? 0 }}" max="{{ max(1, $stats['total']) }}"></progress>
                            <span class="text-right font-semibold">{{ number_format($stats[$key] ?? 0) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>

    {{-- Recent applications --}}
    <section class="rounded-box border border-base-300 bg-base-100 p-4">
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-bold text-lg">Latest applications</h2>
            <x-button label="View all" icon="o-arrow-right" class="btn-ghost btn-sm" :link="route('reports.applications')" />
        </div>
        <ul class="divide-y divide-base-300">
            @forelse($recentApplications as $application)
                @if($application->customerprofession?->customer)
                    <li wire:key="recent-{{ $application->id }}">
                        <a href="{{ route('customers.show', $application->customerprofession->customer->uuid) }}" wire:navigate class="flex items-center gap-3 py-3 hover:bg-base-200 rounded-lg px-1">
                            <div class="grow min-w-0">
                                <div class="font-semibold truncate">{{ $application->customerprofession->customer->name }} {{ $application->customerprofession->customer->surname }}</div>
                                <div class="text-xs opacity-60 truncate">{{ $application->customerprofession->profession->name ?? 'N/A' }} · {{ $application->applicationtype->label ?? 'N/A' }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <x-badge :value="$application->status" class="badge-sm {{ $application->status === 'APPROVED' ? 'badge-success' : ($application->status === 'REJECTED' ? 'badge-error' : 'badge-warning') }}" />
                                <div class="text-xs opacity-60 mt-1">{{ $application->created_at->diffForHumans() }}</div>
                            </div>
                        </a>
                    </li>
                @endif
            @empty
                <li class="py-6 text-center opacity-60">No recent applications.</li>
            @endforelse
        </ul>
    </section>

    {{-- Breakdown --}}
    <section class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        @foreach(['By profession' => $applicationsByProfession->take(5), 'By register type' => $applicationsByRegistertype, 'By customer type' => $applicationsByCustomertype] as $title => $items)
            <div class="rounded-box border border-base-300 bg-base-100 p-4">
                <h2 class="font-bold mb-3">{{ $title }}</h2>
                @forelse($items as $item)
                    @php($percent = $applicationStats['total'] > 0 ? min(100, $item['count'] / $applicationStats['total'] * 100) : 0)
                    <div class="mb-3">
                        <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $item['name'] }}</span><span class="font-semibold">{{ $item['count'] }}</span></div>
                        <progress class="progress progress-primary w-full" value="{{ $percent }}" max="100"></progress>
                    </div>
                @empty
                    <div class="opacity-60 text-sm">No data for {{ $selectedYear }}.</div>
                @endforelse
            </div>
        @endforeach
    </section>

    {{-- Reports --}}
    <section>
        <h2 class="font-bold text-lg mb-2">Reports</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach([['reports.applications', 'Applications', 'o-document-text'], ['reports.registrations', 'Registrations', 'o-user-group'], ['reports.revenue', 'Revenue', 'o-banknotes'], ['reports.ministry', 'Ministry', 'o-building-library']] as [$route, $name, $icon])
                <a href="{{ route($route) }}" wire:navigate class="rounded-box border border-base-300 bg-base-100 p-4 flex flex-col items-center gap-2 text-center transition hover:-translate-y-0.5 hover:shadow-md">
                    <x-icon :name="$icon" class="w-7 h-7 text-primary" />
                    <span class="text-sm font-medium">{{ $name }}</span>
                </a>
            @endforeach
        </div>
    </section>
</div>
