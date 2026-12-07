<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />
    <x-card title="Waiting for Council approval to download" subtitle="Approved registration and practising certificates cannot be downloaded until the Council releases them here." separator class="mt-3 border-2 border-gray-200">
        <x-slot:menu>
            <x-input wire:model.live.debounce.400ms="search" placeholder="Search name or number" icon="o-magnifying-glass" />
            @can('councilrelease.approve')
                @if (count($rows))
                    <x-button label="Release all ({{ count($rows) }})" icon="o-check-badge" class="btn-primary" wire:click="releaseall" wire:confirm="Release every certificate listed?" spinner />
                @endif
            @endcan
        </x-slot:menu>

        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Practitioner</th><th>Profession</th><th>Certificate</th><th>Approved</th><th>CPD points</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    @php $m = $row['model']; $c = $cpd[$row['id']] ?? null; @endphp
                    <tr wire:key="rel-{{ $row['type'] }}-{{ $row['id'] }}">
                        <td>{{ $m->customerprofession?->customer?->name }} {{ $m->customerprofession?->customer?->surname }}<div class="text-xs opacity-60">{{ $m->customerprofession?->registrationnumber ?: $m->customerprofession?->customer?->regnumber }}</div></td>
                        <td>{{ $m->customerprofession?->profession?->name }}</td>
                        <td>@if ($row['type'] === 'practising') Practising {{ $m->year }} @else Registration @endif</td>
                        <td>{{ $row['when'] ? \Carbon\Carbon::parse($row['when'])->format('d M Y') : '' }}</td>
                        <td>
                            @if ($c)
                                <x-badge value="{{ rtrim(rtrim(number_format($c['points'], 1), '0'), '.') }} / {{ $c['required'] }}" class="{{ $c['met'] ? 'badge-success' : 'badge-error' }}" />
                            @else
                                <span class="opacity-50 text-sm">n/a</span>
                            @endif
                        </td>
                        <td class="text-right">
                            @can('councilrelease.approve')
                                @if ($row['type'] === 'practising')
                                    <x-button label="Condition" icon="o-pencil-square" class="btn-sm btn-outline" wire:click="opencondition({{ $row['id'] }})" />
                                @endif
                            @endcan
                            <x-button label="View" icon="o-eye" class="btn-sm btn-outline" :link="route('councilrelease.preview', ['type' => $row['type'], 'id' => $row['id']])" external />
                            @can('councilrelease.approve')
                                <x-button label="Release" icon="o-check-badge" class="btn-sm btn-primary" wire:click="release('{{ $row['type'] }}', {{ $row['id'] }})" wire:confirm="Release this certificate for download?" spinner />
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-8 opacity-60">Nothing is waiting for the Council.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <x-modal wire:model="conditionmodal" title="Condition on the certificate" subtitle="{{ $condition_for }}" separator>
        <p class="text-sm mb-3">This is the condition printed on this practising certificate. Change it if it is not right; only this certificate changes, not the profession's condition. Leave it empty for no condition.</p>
        @if ($condition_standard !== '')
            <p class="text-xs opacity-70 mb-2">Standard condition for this register: {{ $condition_standard }}</p>
        @endif
        <x-textarea wire:model="condition_text" rows="4" placeholder="Condition" />
        <x-slot:actions>
            <x-button label="Cancel" @click="$wire.conditionmodal = false" />
            <x-button label="Save" class="btn-primary" wire:click="savecondition" spinner="savecondition" />
        </x-slot:actions>
    </x-modal>
</div>
