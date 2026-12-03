<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    <x-card title="Council release of practising certificates" subtitle="Approved certificates cannot be downloaded until the Council releases them here." separator class="mt-3 border-2 border-gray-200">
        <x-slot:menu>
            <x-input wire:model.live.debounce.400ms="search" placeholder="Search name or number" icon="o-magnifying-glass" />
        </x-slot:menu>

        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Practitioner</th><th>Profession</th><th>Type</th><th>Year</th><th>Valid until</th><th>CPD points</th><th></th></tr></thead>
                <tbody>
                @forelse ($applications as $app)
                    @php $c = $cpd[$app->id] ?? null; $renewal = (int) $app->applicationtype_id !== 1; @endphp
                    <tr wire:key="rel-{{ $app->id }}">
                        <td>{{ $app->customerprofession?->customer?->name }} {{ $app->customerprofession?->customer?->surname }}<div class="text-xs opacity-60">{{ $app->customerprofession?->registrationnumber ?: $app->customerprofession?->customer?->regnumber }}</div></td>
                        <td>{{ $app->customerprofession?->profession?->name }}</td>
                        <td>{{ $app->applicationtype?->name ?? 'N/A' }}</td>
                        <td>{{ $app->year }}</td>
                        <td>{{ $app->certificate_expiry_date?->format('d M Y') }}</td>
                        <td>
                            @if ($renewal && $c)
                                <x-badge value="{{ rtrim(rtrim(number_format($c['points'], 1), '0'), '.') }} / {{ $c['required'] }}" class="{{ $c['met'] ? 'badge-success' : 'badge-error' }}" />
                            @else
                                <span class="opacity-50 text-sm">n/a</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @can('councilrelease.approve')
                                <x-button label="Release" icon="o-check-badge" class="btn-sm btn-primary" wire:click="release({{ $app->id }})" wire:confirm="Release this certificate for download?" spinner />
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-8 opacity-60">Nothing is waiting for the Council.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $applications->links() }}</div>
    </x-card>
</div>
