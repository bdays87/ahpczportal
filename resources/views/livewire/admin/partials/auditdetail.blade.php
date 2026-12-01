@php
    use App\Services\Tracking\AuditDetails;
    use App\Services\Tracking\SessionTracker;

    $log = $detail['log'];
    $session = $detail['session'];
    $visit = $detail['visit'];
    $old = $log->old_values ?? [];
    $new = $log->new_values ?? [];
    $columns = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
    $show = fn ($v) => $v === null ? '—' : (is_scalar($v) ? (string) $v : json_encode($v));
@endphp

<div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
    <div class="border border-base-300 rounded-lg p-3">
        <div class="font-bold mb-1">What happened</div>
        <div><span class="text-gray-500">When:</span> {{ SessionTracker::local($log->created_at) }}</div>
        <div><span class="text-gray-500">Action:</span> <strong>{{ str_replace('_', ' ', $log->action) }}</strong></div>
        <div><span class="text-gray-500">Record:</span> {{ $detail['reference']['record'] ?: '-' }} <span class="text-xs text-gray-400">{{ $log->table_name }} {{ $log->record_id ? '#'.$log->record_id : '' }}</span></div>
        @if($detail['reference']['customer'])<div><span class="text-gray-500">Customer:</span> {{ $detail['reference']['customer'] }}</div>@endif
        <div class="break-all"><span class="text-gray-500">Done from:</span> {{ $log->operation ?: '-' }}</div>
        @if($log->notes)<div><span class="text-gray-500">Note:</span> {{ $log->notes }}</div>@endif
    </div>
    <div class="border border-base-300 rounded-lg p-3">
        <div class="font-bold mb-1">Who, from where</div>
        <div><span class="text-gray-500">User:</span> <strong>{{ $log->user_name ?: ($log->username ?: '-') }}</strong></div>
        <div><span class="text-gray-500">Signs in as:</span> {{ $log->username ?: '-' }} (user id {{ $log->user_id ?: '-' }})</div>
        <div><span class="text-gray-500">IP address:</span> {{ $log->ip ?: '-' }}</div>
        <div><span class="text-gray-500">Location:</span> {{ $session?->locationLabel() ?? ($log->location ?: 'Not recorded') }}
            @if($session?->mapUrl())<a class="link link-primary" href="{{ $session->mapUrl() }}" target="_blank" rel="noopener">map</a>@endif</div>
        <div><span class="text-gray-500">Device:</span> {{ $session?->deviceLabel() ?? ($log->device ?: '-') }}</div>
        <div class="break-all text-xs text-gray-400">{{ $log->user_agent }}</div>
    </div>
    <div class="border border-base-300 rounded-lg p-3">
        <div class="font-bold mb-1">Sign-in and time spent</div>
        @if($session)
            <div><span class="text-gray-500">Signed in:</span> {{ SessionTracker::local($session->login_at) }}</div>
            <div><span class="text-gray-500">Status:</span> {{ $session->stateLabel() }} {{ $session->logout_at ? '('.SessionTracker::local($session->logout_at).')' : '' }}</div>
            <div><span class="text-gray-500">Length of session:</span> {{ SessionTracker::duration($session->durationSeconds()) }}</div>
            @if($session->new_device)<div class="text-warning font-semibold">First time this account used this device</div>@endif
            @if($visit)
                <div><span class="text-gray-500">Screen:</span> {{ $visit->title ?: $visit->url }}</div>
                <div><span class="text-gray-500">Active time on that screen:</span> {{ SessionTracker::duration($visit->active_seconds) }} (opened {{ SessionTracker::local($visit->started_at, 'H:i:s') }})</div>
            @endif
        @else
            <div class="text-gray-500">No sign-in details were recorded for this entry (it is older than login tracking, or was done by the system).</div>
        @endif
    </div>
    <div class="border border-base-300 rounded-lg p-3">
        <div class="font-bold mb-1">Request</div>
        <div class="break-all"><span class="text-gray-500">Page:</span> {{ $log->http_method }} {{ $log->url ?: '-' }}</div>
        <div><span class="text-gray-500">Entry number:</span> {{ $log->id }}</div>
        <div class="break-all"><span class="text-gray-500">Action group:</span> {{ $log->batch_id ?: '-' }}</div>
    </div>
</div>

@if(count($columns))
    <div class="font-bold mt-4">Record before and after</div>
    <div class="overflow-x-auto">
        <table class="table table-sm table-zebra">
            <thead>
                <tr>
                    <th>Field</th>
                    @if($log->old_values !== null)<th>Before</th>@endif
                    @if($log->new_values !== null)<th>{{ $log->old_values !== null ? 'After' : 'Value' }}</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach($columns as $column)
                    <tr>
                        <td class="font-mono text-xs">{{ $column }}</td>
                        @if($log->old_values !== null)<td class="break-all {{ $log->new_values !== null ? 'text-error' : '' }}">{{ $show($old[$column] ?? null) }}</td>@endif
                        @if($log->new_values !== null)<td class="break-all {{ $log->old_values !== null ? 'text-success' : '' }}">{{ $show($new[$column] ?? null) }}</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@foreach(['history' => 'Full history of this record', 'together' => 'Changed in the same action', 'insession' => 'What else this user did within 15 minutes'] as $key => $heading)
    @if($detail[$key]->count() > ($key === 'history' ? 1 : 0))
        <details class="mt-3 border border-base-300 rounded-lg p-3" @if($key === 'history') open @endif>
            <summary class="cursor-pointer font-bold">{{ $heading }} ({{ $detail[$key]->count() }})</summary>
            <div class="overflow-x-auto">
                <table class="table table-xs">
                    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th><th></th></tr></thead>
                    <tbody>
                        @foreach($detail[$key] as $row)
                            <tr wire:key="{{ $key }}-{{ $row->id }}" @class(['font-bold' => $row->id === $log->id])>
                                <td class="whitespace-nowrap">{{ SessionTracker::local($row->created_at) }}</td>
                                <td>{{ $row->user_name ?: $row->username }}</td>
                                <td>{{ str_replace('_', ' ', $row->action) }}</td>
                                <td>{{ AuditDetails::thing($row->table_name) }} {{ $row->record_id ? '#'.$row->record_id : '' }}</td>
                                <td>{{ AuditDetails::summary($row) }}</td>
                                <td>@if($row->id !== $log->id)<x-button icon="o-eye" class="btn-xs btn-ghost" wire:click="view({{ $row->id }})" />@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
@endforeach
