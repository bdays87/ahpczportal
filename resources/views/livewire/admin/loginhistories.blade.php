@php
    use App\Services\Tracking\AuditDetails;
    use App\Services\Tracking\SessionTracker;
@endphp
<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="{{ $own ? 'My sign-ins' : 'Login history' }}"
        subtitle="{{ $own ? 'Where your account has been used. If one was not you, sign it out and change your password.' : 'Every sign-in and failed attempt: who, when, how long, from which device and place.' }}"
        separator class="mt-5 border-2 border-gray-200">
        <x-slot:menu>
            <x-button label="Download CSV" icon="o-arrow-down-tray" class="btn-sm btn-outline" wire:click="export" spinner="export" />
        </x-slot:menu>

        @unless($own)
            <div class="flex gap-2 mb-3">
                <x-button label="Sign-ins" class="btn-sm {{ $tab === 'signins' ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('signins')" />
                <x-button label="Patterns by user" class="btn-sm {{ $tab === 'patterns' ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('patterns')" />
            </div>
        @endunless

        <div class="grid grid-cols-1 md:grid-cols-5 gap-2 mb-3 items-end">
            <div class="md:col-span-2">
                <x-input placeholder="Search name, IP, town, browser, device" wire:model.live.debounce.500ms="search" icon="o-magnifying-glass" />
            </div>
            <x-select wire:model.live="status" placeholder="All results" option-label="name" option-value="id"
                :options="[['id'=>'success','name'=>'Successful'],['id'=>'failed','name'=>'Failed'],['id'=>'blocked','name'=>'Blocked']]" />
            <x-input type="date" label="From" wire:model.live="from" />
            <x-input type="date" label="To" wire:model.live="to" />
            <x-checkbox label="Only unusual: new device, new place or failed" wire:model.live="flagged" class="md:col-span-3" />
        </div>

        <div class="overflow-x-auto">
            @if($rows)
                <table class="table table-zebra table-sm">
                    <thead>
                        <tr><th>Signed in</th><th>Who</th><th>Result</th><th>Duration</th><th>Device</th><th>IP address</th><th>Location</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr wire:key="login-{{ $row->id }}">
                                <td class="whitespace-nowrap">{{ SessionTracker::local($row->login_at) }}</td>
                                <td>
                                    <div class="font-semibold">{{ $row->user_name ?: ($row->username ?: $row->identifier) }}</div>
                                    <div class="text-xs text-gray-400">{{ $row->username }}</div>
                                </td>
                                <td>
                                    <x-badge :value="$row->stateLabel()" class="badge-sm badge-soft {{ $row->status !== 'success' ? 'badge-error' : ($row->isOpen() ? 'badge-success' : 'badge-ghost') }}" />
                                    @if($row->new_device)<x-badge value="New device" class="badge-sm badge-warning" />@endif
                                    @if($row->new_location)<x-badge value="New place" class="badge-sm badge-warning" />@endif
                                    @if($row->id === $currentId)<x-badge value="This session" class="badge-sm badge-info" />@endif
                                </td>
                                <td class="whitespace-nowrap">{{ $row->status === 'success' ? SessionTracker::duration($row->durationSeconds()) : '-' }}</td>
                                <td>{{ $row->deviceLabel() }}</td>
                                <td>{{ $row->ip }}</td>
                                <td>{{ $row->locationLabel() }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <x-button icon="o-eye" class="btn-xs btn-outline" wire:click="view({{ $row->id }})" tooltip-left="Details" />
                                    @if($row->isOpen() && $row->id !== $currentId)
                                        <x-button icon="o-power" class="btn-xs btn-error" wire:click="endSession({{ $row->id }})"
                                            wire:confirm="Sign this session out?" tooltip-left="Sign it out" />
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-gray-400">Nothing matches.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="table table-zebra table-sm">
                    <thead>
                        <tr><th>User</th><th>Sign-ins</th><th>Failed</th><th>Devices</th><th>IP addresses</th><th>Places</th><th>New devices</th><th>Time signed in</th><th>Last</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse($patterns as $p)
                            <tr wire:key="pattern-{{ $p->account }}">
                                <td><div class="font-semibold">{{ $p->user_name ?: $p->username }}</div><div class="text-xs text-gray-400">{{ $p->username }}</div></td>
                                <td>{{ $p->successes }}</td>
                                <td class="{{ $p->failures ? 'text-error font-bold' : '' }}">{{ $p->failures }}</td>
                                <td>{{ $p->devices }}</td>
                                <td>{{ $p->addresses }}</td>
                                <td>{{ $p->places }}</td>
                                <td class="{{ $p->new_devices ? 'text-warning font-bold' : '' }}">{{ (int) $p->new_devices }}</td>
                                <td>{{ SessionTracker::duration((int) $p->seconds) }}</td>
                                <td class="whitespace-nowrap">{{ SessionTracker::local(\Illuminate\Support\Carbon::parse($p->last_at), 'd M H:i') }}</td>
                                <td><x-button label="Show" class="btn-xs btn-outline" x-on:click="$wire.search = {{ \Illuminate\Support\Js::from($p->username) }}; $wire.setTab('signins')" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-gray-400">Nothing matches.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        @if($rows)<div class="mt-3">{{ $rows->links() }}</div>@endif
    </x-card>

    <x-modal wire:model="modal" title="Sign-in details" box-class="max-w-4xl" separator>
        @if($selected)
            @php($d = $selected->device_details ?? [])
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                <div class="border border-base-300 rounded-lg p-3">
                    <div class="font-bold mb-1">Sign-in</div>
                    <div><span class="text-gray-500">User:</span> {{ $selected->user_name ?: $selected->username }}</div>
                    <div><span class="text-gray-500">Typed to sign in:</span> {{ $selected->identifier ?: '-' }}</div>
                    <div><span class="text-gray-500">Result:</span> {{ $selected->stateLabel() }}</div>
                    <div><span class="text-gray-500">Signed in:</span> {{ SessionTracker::local($selected->login_at) }}</div>
                    <div><span class="text-gray-500">Last activity:</span> {{ SessionTracker::local($selected->last_activity_at) ?: '-' }}</div>
                    <div><span class="text-gray-500">Signed out:</span> {{ SessionTracker::local($selected->logout_at) ?: '-' }}</div>
                    <div><span class="text-gray-500">Duration:</span> {{ SessionTracker::duration($selected->durationSeconds()) }}</div>
                </div>
                <div class="border border-base-300 rounded-lg p-3">
                    <div class="font-bold mb-1">Place</div>
                    <div><span class="text-gray-500">IP address:</span> {{ $selected->ip }}</div>
                    @if($selected->forwarded_for)<div><span class="text-gray-500">Forwarded for:</span> {{ $selected->forwarded_for }}</div>@endif
                    <div><span class="text-gray-500">Location:</span> {{ $selected->locationLabel() }}</div>
                    <div><span class="text-gray-500">Source:</span> {{ ['browser' => "the user's browser", 'ip' => 'the IP address (approximate)'][$selected->location_source] ?? '-' }}{{ $selected->accuracy ? ', within about '.number_format($selected->accuracy).' m' : '' }}</div>
                    <div><span class="text-gray-500">Internet provider:</span> {{ $selected->isp ?: '-' }}</div>
                    @if($selected->mapUrl())<a class="link link-primary" href="{{ $selected->mapUrl() }}" target="_blank" rel="noopener">Open on a map</a>@endif
                </div>
                <div class="border border-base-300 rounded-lg p-3 md:col-span-2">
                    <div class="font-bold mb-1">Device</div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4">
                        @foreach(['Kind' => $selected->device_type, 'Model' => $selected->device_model, 'System' => $selected->os, 'Browser' => $selected->browser,
                            'Screen' => $d['screen'] ?? null, 'Window' => $d['window'] ?? null, 'Time zone' => $d['timezone'] ?? null, 'Language' => $d['language'] ?? null,
                            'Processors' => $d['processors'] ?? null, 'Memory (GB)' => $d['memory'] ?? null, 'Touch points' => $d['touch'] ?? null, 'Connection' => $d['connection'] ?? null,
                            'Device id' => $selected->device_id, 'Fingerprint' => $selected->fingerprint] as $label => $value)
                            <div class="break-all"><span class="text-gray-500">{{ $label }}:</span> {{ $value === null || $value === '' ? '-' : $value }}</div>
                        @endforeach
                    </div>
                    <div class="break-all text-xs text-gray-400 mt-1">{{ $selected->user_agent }}</div>
                </div>
            </div>

            <div class="font-bold mt-4">Screens opened and active time ({{ $visits->count() }})</div>
            <div class="overflow-x-auto">
                <table class="table table-xs table-zebra">
                    <thead><tr><th>Opened</th><th>Screen</th><th>Address</th><th class="text-right">Active time</th></tr></thead>
                    <tbody>
                        @forelse($visits as $visit)
                            <tr>
                                <td class="whitespace-nowrap">{{ SessionTracker::local($visit->started_at, 'd M H:i:s') }}</td>
                                <td>{{ $visit->title }}</td>
                                <td class="break-all">{{ $visit->url }}</td>
                                <td class="text-right whitespace-nowrap">{{ SessionTracker::duration($visit->active_seconds) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-gray-400">None recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @unless($own)
                <div class="font-bold mt-4">Changes made in this session ({{ $changes->count() }})</div>
                <div class="overflow-x-auto">
                    <table class="table table-xs table-zebra">
                        <thead><tr><th>When</th><th>Action</th><th>Record</th><th>Details</th></tr></thead>
                        <tbody>
                            @forelse($changes as $change)
                                <tr>
                                    <td class="whitespace-nowrap">{{ SessionTracker::local($change->created_at, 'd M H:i:s') }}</td>
                                    <td>{{ str_replace('_', ' ', $change->action) }}</td>
                                    <td>{{ AuditDetails::thing($change->table_name) }} {{ $change->record_id ? '#'.$change->record_id : '' }}</td>
                                    <td>{{ AuditDetails::summary($change) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-gray-400">No changes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endunless
        @endif
        <x-slot:actions>
            <x-button label="Close" @click="$wire.modal = false" />
        </x-slot:actions>
    </x-modal>
</div>
