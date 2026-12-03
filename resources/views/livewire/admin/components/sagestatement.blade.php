<div @if($waiting) wire:poll.5s @endif>
    @if($allowed)
        <x-card title="Financial statement" subtitle="Your account as recorded by the council" class="mt-5 border-2 border-gray-200" separator>
            <div class="flex flex-wrap items-end gap-3">
                <x-input label="From" type="date" wire:model="from" />
                <x-input label="To" type="date" wire:model="to" />
                <x-button label="Refresh financial statement" icon="o-arrow-path" class="btn-primary" wire:click="refreshFromSage" spinner="refreshFromSage" />
                @if($ready)
                    <x-button label="Print" icon="o-printer" class="btn-outline" external
                        :link="route('finance.sagestatement', ['customer' => $customer->id, 'format' => 'pdf', 'view' => 1])" />
                    <x-button label="Download PDF" icon="o-document-arrow-down" class="btn-outline" no-wire-navigate
                        :link="route('finance.sagestatement', ['customer' => $customer->id, 'format' => 'pdf'])" />
                    <x-button label="Excel" icon="o-table-cells" class="btn-outline" no-wire-navigate
                        :link="route('finance.sagestatement', ['customer' => $customer->id, 'format' => 'csv'])" />
                @endif
            </div>

            @if(! $hasCodes)
                <x-alert class="alert-warning mt-4" icon="o-exclamation-triangle"
                    title="There is no registration number yet, so there is no account statement to show yet." />
            @elseif($waiting && $online)
                <x-alert class="alert-info mt-4" icon="o-arrow-path" title="Refreshing your financial statement. This usually takes about a minute." />
            @elseif($waiting)
                <x-alert class="alert-warning mt-4" icon="o-signal-slash"
                    title="Your statement has been requested and will appear as soon as the accounts system is reachable." />
            @elseif($accounts->isEmpty())
                <div class="text-center text-gray-500 p-5">Press "Refresh financial statement" to load your statement.</div>
            @endif

            @foreach($accounts as $account)
                <div class="mt-6" wire:key="sage-account-{{ $account->id }}">
                    <div class="flex flex-wrap justify-between items-center gap-2">
                        <h3 class="font-bold">Account {{ $account->sage_customer_code }}</h3>
                        @if($account->as_of_date)
                            <div class="font-bold {{ $account->current_balance > 0 ? 'text-red-600' : 'text-green-700' }}">
                                {{ number_format(abs($account->current_balance), 2) }}
                                {{ $account->current_balance > 0 ? 'due' : ($account->current_balance < 0 ? 'in credit' : 'settled') }}
                            </div>
                        @endif
                    </div>

                    @if($account->sage_error)
                        <x-alert class="alert-error mt-2" icon="o-x-circle" :title="$account->sage_error" />
                    @endif

                    @if($account->as_of_date)
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mt-2">
                            @foreach(['0–30 days' => $account->current, '31–60 days' => $account->days_30, '61–90 days' => $account->days_60, 'Over 90 days' => $account->days_90_plus] as $label => $amount)
                                <div class="border border-base-300 rounded p-2">
                                    <div class="text-xs text-gray-500">{{ $label }}</div>
                                    <div class="font-semibold">{{ number_format($amount, 2) }}</div>
                                </div>
                            @endforeach
                        </div>
                        <div class="text-xs text-gray-500 mt-1">Balance as at {{ $account->as_of_date->format('d M Y H:i') }}</div>
                    @endif

                    @if($account->transactions_synced_at)
                        <div class="text-xs text-gray-500 mt-3">
                            Transactions {{ $account->transactions_from?->format('d M Y') }} to {{ $account->transactions_to?->format('d M Y') }},
                            read {{ $account->transactions_synced_at->format('d M Y H:i') }}
                        </div>
                        <div class="overflow-x-auto">
                            <table class="table table-zebra table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Reference</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th class="text-right">Debit</th>
                                        <th class="text-right">Credit</th>
                                        <th class="text-right">Outstanding</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($account->transactions ?? [] as $line)
                                        <tr>
                                            <td class="whitespace-nowrap">{{ $line['date'] ? \Illuminate\Support\Carbon::parse($line['date'])->format('d M Y') : '' }}</td>
                                            <td>{{ $line['reference'] }}</td>
                                            <td>{{ $line['type'] }}</td>
                                            <td>{{ $line['description'] }}</td>
                                            <td class="text-right">{{ $line['debit'] ? number_format($line['debit'], 2) : '' }}</td>
                                            <td class="text-right">{{ $line['credit'] ? number_format($line['credit'], 2) : '' }}</td>
                                            <td class="text-right">{{ $line['outstanding'] ? number_format($line['outstanding'], 2) : '' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-gray-500">No transactions in this period.</td></tr>
                                    @endforelse
                                    @if(count($account->transactions ?? []))
                                        <tr class="font-bold border-t-2">
                                            <td></td><td></td><td></td><td>Total for the period</td>
                                            <td class="text-right">{{ number_format(array_sum(array_column($account->transactions, 'debit')), 2) }}</td>
                                            <td class="text-right">{{ number_format(array_sum(array_column($account->transactions, 'credit')), 2) }}</td>
                                            <td></td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-card>
    @endif
</div>
