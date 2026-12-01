@php
    use App\Services\Tracking\AuditDetails;
    use App\Services\Tracking\FinanceAuditReport;
    use App\Services\Tracking\SessionTracker;
    $options = fn (array $list) => collect($list)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all();
@endphp
<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="Finance Audit" subtitle="Who created, changed or deleted invoices, receipts, payments, fees and accounts, from which device and place." separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            <x-button label="PDF" icon="o-document-arrow-down" class="btn-sm btn-primary" no-wire-navigate
                :link="route('financeaudit.download', ['format' => 'pdf'] + $query)" />
            <x-button label="Excel" icon="o-table-cells" class="btn-sm btn-outline" no-wire-navigate
                :link="route('financeaudit.download', ['format' => 'csv'] + $query)" />
        </x-slot:menu>

        @if(session('error'))<x-alert class="alert-error mb-3" :title="session('error')" />@endif

        <div class="flex flex-wrap gap-2 mb-3">
            @foreach(FinanceAuditReport::VIEWS as $key => $label)
                <x-button label="{{ $label }}" class="btn-sm {{ $tab === $key ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('{{ $key }}')" />
            @endforeach
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mb-3 items-end">
            <x-input type="date" label="From" wire:model.live="from" />
            <x-input type="date" label="To" wire:model.live="to" />
            <x-input label="User" placeholder="Name or username" wire:model.live.debounce.500ms="user" icon="o-user" />
            <x-select label="Area" wire:model.live="group" placeholder="All finance" option-label="name" option-value="id"
                :options="collect(array_keys(config('tracking.finance_tables')))->map(fn ($g) => ['id' => $g, 'name' => $g])->all()" />
            <div class="md:col-span-2">
                <x-input placeholder="Search invoice number, amount, reference, IP" wire:model.live.debounce.500ms="search" icon="o-magnifying-glass" />
            </div>
            <x-select wire:model.live="action" placeholder="All actions" option-label="name" option-value="id"
                :options="$options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored'])" />
            @if($tab === 'exceptions')
                <x-select wire:model.live="exception" option-label="name" option-value="id" :options="$options(FinanceAuditReport::EXCEPTIONS)" />
            @endif
        </div>

        @if($tab === 'exceptions')
            <p class="text-xs text-gray-500 mb-2">Office hours are {{ sprintf('%02d:00', config('tracking.office_hours.from')) }} to {{ sprintf('%02d:00', config('tracking.office_hours.to')) }}, Monday to Friday. An entry here is something to check, not proof that anything is wrong.</p>
        @endif

        <div class="overflow-x-auto">
            @if($logs)
                <table class="table table-zebra table-sm">
                    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>What changed</th><th>IP / device / place</th><th></th></tr></thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr wire:key="fa-{{ $log->id }}">
                                <td class="whitespace-nowrap">{{ SessionTracker::local($log->created_at) }}</td>
                                <td><div class="font-semibold">{{ $log->user_name ?: $log->username }}</div><div class="text-xs text-gray-400">{{ $log->username }}</div></td>
                                <td><x-badge :value="str_replace('_', ' ', $log->action)" class="badge-sm badge-soft {{ ['created' => 'badge-success', 'updated' => 'badge-info', 'deleted' => 'badge-error'][$log->action] ?? 'badge-ghost' }}" /></td>
                                <td><div>{{ $references[$log->id]['record'] }}</div><div class="text-xs text-gray-400">{{ $references[$log->id]['customer'] }}</div></td>
                                <td class="max-w-md text-xs">{{ AuditDetails::summary($log) }}</td>
                                <td class="text-xs"><div>{{ $log->ip ?: '-' }}</div><div class="text-gray-400">{{ $log->device }}</div><div class="text-gray-400">{{ $log->location }}</div></td>
                                <td><x-button icon="o-eye" class="btn-xs btn-outline" wire:click="view({{ $log->id }})" tooltip-left="Full details" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-gray-400">Nothing matches.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="table table-zebra table-sm">
                    <thead><tr><th>User</th><th>Created</th><th>Changed</th><th>Deleted</th><th>Invoices</th><th>Receipts</th><th>Sign-ins</th><th>Devices</th><th>IPs</th><th>Signed in for</th><th>On finance screens</th><th>Last change</th><th></th></tr></thead>
                    <tbody>
                        @forelse($users as $u)
                            <tr wire:key="fu-{{ $u->user_id }}">
                                <td><div class="font-semibold">{{ $u->user_name ?: $u->username }}</div><div class="text-xs text-gray-400">{{ $u->username }}</div></td>
                                <td>{{ (int) $u->created }}</td>
                                <td>{{ (int) $u->updated }}</td>
                                <td class="{{ $u->deleted ? 'text-error font-bold' : '' }}">{{ (int) $u->deleted }}</td>
                                <td>{{ (int) $u->invoices }}</td>
                                <td>{{ (int) $u->receipts }}</td>
                                <td>{{ $u->sessions }}</td>
                                <td>{{ $u->devices }}</td>
                                <td>{{ (int) $u->addresses }}</td>
                                <td class="whitespace-nowrap">{{ SessionTracker::duration($u->signed_in_seconds) }}</td>
                                <td class="whitespace-nowrap">{{ SessionTracker::duration($u->finance_seconds) }}</td>
                                <td class="whitespace-nowrap">{{ SessionTracker::local(\Illuminate\Support\Carbon::parse($u->last_at), 'd M H:i') }}</td>
                                <td><x-button label="Show" class="btn-xs btn-outline" wire:click="showUser({{ \Illuminate\Support\Js::from($u->username) }})" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="text-center text-gray-400">Nothing in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        @if($logs)<div class="mt-3">{{ $logs->links() }}</div>@endif
    </x-card>

    <x-modal wire:model="modal" title="Full details" box-class="max-w-5xl" separator>
        @if($detail)
            @include('livewire.admin.partials.auditdetail', ['detail' => $detail])
        @endif
        <x-slot:actions>
            <x-button label="Close" @click="$wire.modal = false" />
        </x-slot:actions>
    </x-modal>
</div>
