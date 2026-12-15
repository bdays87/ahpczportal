<div wire:poll.15s>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    {{-- Is the connector talking to the portal? --}}
    @if($connection['online'])
        <x-alert class="alert-success mt-4" icon="o-check-circle"
            title="Connected to Sage connector. Last contact {{ $connection['at']->diffForHumans() }}." />
    @else
        <x-alert class="alert-error mt-4" icon="o-exclamation-triangle"
            title="{{ $connection['at'] ? 'Not connected: the Sage connector last contacted the portal '.$connection['at']->diffForHumans().'.' : 'Not connected: the Sage connector has not contacted the portal yet.' }} Please tell IT." />
    @endif
    @if($connection['checks'])
        @php $states = array_column($connection['checks'], 0); @endphp
        <x-card class="mt-2 border border-gray-200"
            title="{{ in_array('problem', $states) ? 'Not ready' : (in_array('warning', $states) ? 'Ready, with limits' : 'Ready') }}">
            @foreach($connection['checks'] as [$state, $text])
                <div class="flex items-center gap-2 py-1">
                    <x-icon :name="$state === 'ok' ? 'o-check-circle' : ($state === 'warning' ? 'o-exclamation-triangle' : 'o-x-circle')"
                        class="w-5 h-5 shrink-0 {{ $state === 'ok' ? 'text-green-600' : ($state === 'warning' ? 'text-amber-600' : 'text-red-600') }}" />
                    <span>{{ $text }}</span>
                </div>
            @endforeach
        </x-card>
    @endif

    <p class="text-sm text-gray-500 mt-3">
        Approved practitioners and paid invoices are sent to Sage automatically. Use <strong>Send to Sage</strong>
        for an older record, or to try a failed one again. This page refreshes by itself.
    </p>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3">
        @foreach(['customers' => 'Customers', 'invoices' => 'Paid invoices', 'receipts' => 'Receipts'] as $key => $label)
            <x-card title="{{ $label }}" class="border border-gray-200">
                <div class="flex gap-6">
                    <div><div class="text-2xl font-bold text-green-600">{{ $stats[$key]['synced'] }}</div><div class="text-xs text-gray-500">In Sage</div></div>
                    <div><div class="text-2xl font-bold text-amber-600">{{ $stats[$key]['queued'] }}</div><div class="text-xs text-gray-500">Queued</div></div>
                    <div><div class="text-2xl font-bold text-red-600">{{ $stats[$key]['failed'] }}</div><div class="text-xs text-gray-500">Failed</div></div>
                </div>
            </x-card>
        @endforeach
    </div>

    <x-card class="mt-4 border border-gray-200">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <div class="flex gap-2">
                <x-button label="Customers" class="btn-sm {{ $activeTab === 'customers' ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('customers')" />
                <x-button label="Paid invoices" class="btn-sm {{ $activeTab === 'invoices' ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('invoices')" />
                <x-button label="Receipts" class="btn-sm {{ $activeTab === 'receipts' ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('receipts')" />
            </div>
            @if($activeTab === 'customers' && $unsent > 0)
                <x-button label="Send all ({{ $unsent }})" icon="o-paper-airplane" class="btn-sm btn-primary"
                    wire:click="sendAllCustomers" spinner="sendAllCustomers"
                    wire:confirm="Send {{ $unsent }} practitioners to Sage? A customer that already exists in Sage with the same code will have its name and contact details replaced by the portal's. This cannot be undone from the portal." />
            @endif
            @if($stats[$activeTab]['failed'] > 0)
                <x-button label="Try all failed again" icon="o-arrow-path" class="btn-sm btn-warning"
                    wire:click="retryAllFailed" wire:confirm="Send all failed records to Sage again?" spinner />
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-2 mt-3">
            <div class="md:col-span-3">
                <x-input placeholder="{{ $activeTab === 'customers' ? 'Search name or registration number' : ($activeTab === 'receipts' ? 'Search receipt number, invoice number or name' : 'Search invoice number, name or registration number') }}"
                    wire:model.live.debounce.400ms="search" icon="o-magnifying-glass" />
            </div>
            <select class="select select-bordered w-full" wire:change="setFilter($event.target.value)">
                @foreach(['all' => 'All', 'notsent' => 'Not sent', 'queued' => 'Queued', 'synced' => 'In Sage', 'failed' => 'Failed'] as $value => $label)
                    <option value="{{ $value }}" @selected($filterStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="overflow-x-auto mt-3">
            <table class="table table-zebra">
                <thead>
                    <tr>
                        @if($activeTab === 'customers')
                            <th>Registration no.</th><th>Name</th><th>Profession</th>
                        @elseif($activeTab === 'receipts')
                            <th>Receipt</th><th>Invoice</th><th>Amount</th>
                        @else
                            <th>Invoice</th><th>Customer</th><th>Amount</th>
                        @endif
                        <th>Sage</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $isCustomer = $activeTab === 'customers';
                            $status = $row->sage_sync_status;
                            $isReceipt = $activeTab === 'receipts';
                            $problem = $status === 'SYNCED' ? null : ($isCustomer ? $this->customerProblem($row) : ($isReceipt ? $this->receiptProblem($row) : $this->invoiceProblem($row)));
                        @endphp
                        <tr wire:key="{{ $activeTab }}-{{ $row->id }}">
                            @if($isCustomer)
                                <td class="font-mono text-sm">{{ $row->registrationnumber ?: '—' }}</td>
                                <td>{{ trim(($row->customer->name ?? '').' '.($row->customer->surname ?? '')) }}</td>
                                <td>{{ $row->profession->name ?? '—' }}</td>
                            @elseif($isReceipt)
                                <td class="font-mono text-sm">
                                    {{ $row->receipt_number }}
                                    <div class="text-xs text-gray-500 font-sans">{{ trim(($row->customer->name ?? '').' '.($row->customer->surname ?? '')) }}</div>
                                    <div class="text-xs text-gray-500 font-sans">{{ $row->suspense ? strtoupper($row->suspense->source) : '' }}</div>
                                </td>
                                <td class="font-mono text-sm">{{ $row->invoice->invoice_number ?? '—' }}
                                    <div class="text-xs text-gray-500">Sage: {{ $row->invoice->sage_invoice_number ?? 'not yet' }}</div>
                                </td>
                                <td>{{ $row->currency->name ?? '' }} {{ number_format((float) $row->amount, 2) }}</td>
                            @else
                                <td class="font-mono text-sm">
                                    {{ $row->invoice_number }}
                                    <div class="text-xs text-gray-500 font-sans">{{ $row->description }}</div>
                                    @php($item = app(\App\Services\SageItems::class)->resolve($row))
                                    <div class="text-xs font-sans {{ $item['matched'] ? 'opacity-70' : 'text-warning' }}">Sage item: {{ $item['matched'] ? $item['code'] : 'not set' }}</div>
                                </td>
                                <td>{{ trim(($row->customer->name ?? '').' '.($row->customer->surname ?? '')) }}</td>
                                <td>{{ $row->currency->name ?? '' }} {{ number_format((float) $row->amount, 2) }}</td>
                            @endif
                            <td class="max-w-md">
                                @if($status === 'SYNCED')
                                    <x-badge value="In Sage" class="badge-success" />
                                    <div class="text-xs text-gray-500">
                                        {{ $isCustomer ? $row->sage_customer_code : ($isReceipt ? $row->sage_receipt_number : $row->sage_invoice_number) }}
                                        @if($row->sage_synced_at) · {{ \Carbon\Carbon::parse($row->sage_synced_at)->diffForHumans() }} @endif
                                    </div>
                                @elseif($status === 'FAILED')
                                    <x-badge value="Failed" class="badge-error" />
                                    <div class="text-xs text-red-600 break-words">{{ $row->sage_sync_error }}</div>
                                @elseif($status === 'PENDING')
                                    <x-badge value="Queued" class="badge-warning" />
                                @else
                                    <x-badge value="Not sent" class="badge-ghost" />
                                @endif
                                @if($problem)
                                    <div class="text-xs text-amber-700">{{ $problem }}</div>
                                @endif
                            </td>
                            <td class="text-right">
                                @if($status !== 'SYNCED' && $status !== 'PENDING' && ! $problem)
                                    <x-button label="{{ $status === 'FAILED' ? 'Try again' : 'Send to Sage' }}" icon="o-arrow-up-tray"
                                        class="btn-xs btn-primary"
                                        wire:click="{{ $isCustomer ? 'sendCustomer' : ($isReceipt ? 'sendReceipt' : 'sendInvoice') }}({{ $row->id }})" spinner />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-gray-500 p-5">Nothing found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $rows->links() }}</div>
    </x-card>
</div>
