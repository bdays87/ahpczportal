@php
    use App\Services\DataCleanup;
    use App\Services\Tracking\SessionTracker;
    $names = ['users' => 'Practitioner logins', 'suspenses' => 'Wallet payments', 'banktransactions' => 'Bank transactions'];
    $label = fn (string $table) => $names[$table] ?? ucfirst(str_replace('_', ' ', $table));
@endphp
<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-alert class="alert-warning mt-4" icon="o-exclamation-triangle"
        title="This removes records from the live system. Back up the database first, and remove only what you know is test data." />

    <x-card title="Data cleanup" subtitle="1. Choose a type  2. Tick the test records  3. Review, then remove. Every removal can be restored." separator class="mt-4 border border-base-300">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
            <x-select label="Type of record" wire:model.live="type" option-label="name" option-value="id"
                :options="collect(DataCleanup::TYPES)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all()" />
            <x-input type="date" label="Created from" wire:model.live="from" />
            <x-input type="date" label="Created to" wire:model.live="to" />
            <x-input label="Search" placeholder="Name, number, reference" wire:model.live.debounce.500ms="search" icon="o-magnifying-glass" />
        </div>

        <div class="flex flex-wrap items-center gap-2 mt-4">
            <x-button label="Tick all that match (up to {{ DataCleanup::LIMIT }})" class="btn-sm btn-outline" wire:click="selectAll" spinner="selectAll" />
            @if(count($selected))
                <x-button label="Untick all" class="btn-sm btn-ghost" wire:click="clearSelection" />
            @endif
            <div class="grow"></div>
            <x-button label="Review removal ({{ count($selected) }})" icon="o-trash" class="btn-sm btn-error" wire:click="preview" spinner="preview" />
        </div>

        <div class="overflow-x-auto mt-3">
            <table class="table table-zebra table-sm">
                <thead><tr><th></th><th>No.</th><th>Record</th><th>Customer</th><th>Created</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr wire:key="{{ $type }}-{{ $row->id }}">
                            <td><input type="checkbox" class="checkbox checkbox-sm" wire:model.live="selected" value="{{ $row->id }}" aria-label="Select record {{ $row->id }}"></td>
                            <td>{{ $row->id }}</td>
                            <td>{{ DataCleanup::describe($type, $row) }}</td>
                            <td>{{ $row->customer_name ?: '—' }} <span class="text-xs opacity-60">{{ $row->customer_number }}</span></td>
                            <td class="whitespace-nowrap">{{ $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at)->format('d M Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center opacity-60 p-5">Nothing matches.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $rows->links() }}</div>
    </x-card>

    <x-card title="Removals" subtitle="The latest 30. Restore puts everything back as it was." separator class="mt-4 border border-base-300">
        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead><tr><th>#</th><th>When</th><th>By</th><th>Reason</th><th>Removed</th><th></th></tr></thead>
                <tbody>
                    @forelse($batches as $batch)
                        <tr wire:key="batch-{{ $batch->id }}">
                            <td>{{ $batch->id }}</td>
                            <td class="whitespace-nowrap">{{ SessionTracker::local(\Illuminate\Support\Carbon::parse($batch->created_at), 'd M Y H:i') }}</td>
                            <td>{{ $batch->user_name }}</td>
                            <td>{{ $batch->reason }}</td>
                            <td class="text-xs">{{ collect(json_decode($batch->summary, true))->map(fn ($n, $table) => $n.' '.strtolower($label($table)))->implode(', ') }}</td>
                            <td class="text-right">
                                @if($batch->restored_at)
                                    <x-badge value="Restored" class="badge-success badge-sm" />
                                @else
                                    <x-button label="Restore" icon="o-arrow-uturn-left" class="btn-xs btn-outline" wire:click="restore({{ $batch->id }})"
                                        wire:confirm="Put back everything from removal #{{ $batch->id }}?" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center opacity-60">Nothing has been removed.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <x-modal wire:model="modal" title="Review before removing" box-class="max-w-2xl" separator>
        @if($plan)
            <div class="font-semibold mb-2">These will be removed:</div>
            <table class="table table-sm">
                <tbody>
                    @foreach($plan['delete'] as $table => $ids)
                        <tr><td>{{ $label($table) }}</td><td class="text-right font-bold">{{ count($ids) }}</td></tr>
                    @endforeach
                </tbody>
            </table>

            @if($plan['update'])
                <div class="font-semibold mt-3 mb-1">These stay, but change:</div>
                @foreach($plan['update'] as $table => $changes)
                    <div class="text-sm">{{ count($changes) }} {{ strtolower($label($table)) }} become unpaid, unused or unclaimed</div>
                @endforeach
            @endif

            @foreach($plan['warnings'] as $warning)
                <x-alert class="alert-warning mt-2 text-sm" icon="o-exclamation-triangle" :title="$warning" />
            @endforeach

            <div class="space-y-3 mt-4">
                @if($plan['insage'])
                    <x-checkbox label="I know Sage keeps its copy of these records" wire:model="sageok" />
                    @error('sageok') <div class="text-error text-sm">{{ $message }}</div> @enderror
                @endif
                <x-input label="Why are you removing these?" wire:model="reason" placeholder="e.g. Test data from training" />
                <x-input label="Type DELETE to confirm" wire:model="confirmation" autocomplete="off" />
                <x-input label="Your password" type="password" wire:model="password" autocomplete="current-password" />
            </div>
        @endif
        <x-slot:actions>
            <x-button label="Cancel" @click="$wire.modal = false" />
            <x-button label="Remove" icon="o-trash" class="btn-error" wire:click="remove" spinner="remove" />
        </x-slot:actions>
    </x-modal>
</div>
