<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="Audit log" subtitle="Every change made in the system: who did it, when, and what the record was before. Sign-ins are listed too." separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            <x-button label="Download CSV" icon="o-arrow-down-tray" class="btn-sm btn-outline" wire:click="export" spinner="export" />
        </x-slot:menu>

        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-2 mb-3">
            <x-input placeholder="Search record id, screen, values" wire:model.live.debounce.500ms="search" icon="o-magnifying-glass" class="lg:col-span-2" />
            <x-input placeholder="User (username or name)" wire:model.live.debounce.500ms="username" icon="o-user" />
            <x-select wire:model.live="action" placeholder="All actions" option-label="name" option-value="id"
                :options="[['id'=>'created','name'=>'Created'],['id'=>'updated','name'=>'Updated'],['id'=>'deleted','name'=>'Deleted'],['id'=>'restored','name'=>'Restored'],['id'=>'login','name'=>'Sign in'],['id'=>'logout','name'=>'Sign out'],['id'=>'login_failed','name'=>'Failed sign in']]" />
            <x-select wire:model.live="table" placeholder="All tables" :options="$tables->map(fn($t)=>['id'=>$t,'name'=>$t])->all()" option-label="name" option-value="id" />
            <x-button label="Clear" class="btn-outline" wire:click="clear" />
            <x-input type="date" label="From" wire:model.live="from" />
            <x-input type="date" label="To" wire:model.live="to" />
        </div>

        <div class="overflow-x-auto">
            <table class="table table-zebra table-sm">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>Action</th>
                        <th>Table</th>
                        <th>Record</th>
                        <th>Done from</th>
                        <th>IP / device / place</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php
                            $color = match($log->action) {
                                'created' => 'badge-success', 'updated' => 'badge-info', 'deleted' => 'badge-error',
                                'restored' => 'badge-warning', 'login_failed' => 'badge-error', default => 'badge-ghost',
                            };
                        @endphp
                        <tr wire:key="log-{{ $log->id }}">
                            <td class="whitespace-nowrap">{{ \App\Services\Tracking\SessionTracker::local($log->created_at) }}</td>
                            <td>
                                <div class="font-semibold">{{ $log->username ?: '-' }}</div>
                                <div class="text-xs text-gray-400">{{ $log->user_name }}</div>
                            </td>
                            <td><x-badge :value="str_replace('_', ' ', $log->action)" class="{{ $color }} badge-soft badge-sm" /></td>
                            <td>{{ $log->table_name ?: '-' }}</td>
                            <td>{{ $log->record_id ?: '-' }}</td>
                            <td class="max-w-xs truncate" title="{{ $log->operation }}">{{ $log->operation ?: '-' }}</td>
                            <td class="text-xs"><div>{{ $log->ip ?: '-' }}</div><div class="text-gray-400">{{ $log->device }}</div><div class="text-gray-400">{{ $log->location }}</div></td>
                            <td><x-button icon="o-eye" class="btn-xs btn-outline" wire:click="view({{ $log->id }})" tooltip="See details" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-gray-400">Nothing matches.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $logs->links() }}</div>
    </x-card>

    <x-modal wire:model="modal" title="Audit details" box-class="max-w-5xl" separator>
        @if($detail)
            @include('livewire.admin.partials.auditdetail', ['detail' => $detail])
        @endif
        <x-slot:actions>
            <x-button label="Close" @click="$wire.modal = false" />
        </x-slot:actions>
    </x-modal>
</div>
