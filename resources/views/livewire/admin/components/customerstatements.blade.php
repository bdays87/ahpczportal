<div>
    <x-card title="Customer Statement" class="mt-5 border-2 border-gray-200" separator>
        @php($query = array_filter(['from' => $from, 'to' => $to]))
        <div class="flex flex-wrap items-end gap-3">
            <x-input label="From" type="date" wire:model.live="from" />
            <x-input label="To" type="date" wire:model.live="to" />
            @if($allowed)
                <x-button label="Download PDF" icon="o-document-arrow-down" class="btn-primary"
                    :link="route('finance.statement', ['customer' => $customer->id, 'format' => 'pdf'] + $query)" no-wire-navigate />
                <x-button label="Excel" icon="o-table-cells" class="btn-outline"
                    :link="route('finance.statement', ['customer' => $customer->id, 'format' => 'csv'] + $query)" no-wire-navigate />
            @endif
        </div>

        @forelse($statement['currencies'] as $currency => $ledger)
            <div class="flex justify-between items-center mt-5">
                <h3 class="font-bold">{{ $currency }} account</h3>
                <div class="font-bold {{ $ledger['closing'] > 0 ? 'text-red-600' : 'text-green-700' }}">
                    {{ $currency }} {{ number_format(abs($ledger['closing']), 2) }}
                    {{ $ledger['closing'] > 0 ? 'due' : ($ledger['closing'] < 0 ? 'in credit' : 'settled') }}
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="table table-zebra table-sm">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th class="text-right">Debit</th>
                            <th class="text-right">Credit</th>
                            <th class="text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td></td><td></td><td class="italic">Opening balance</td><td></td><td></td>
                            <td class="text-right">{{ number_format($ledger['opening'], 2) }}</td>
                        </tr>
                        @foreach($ledger['rows'] as $row)
                            <tr>
                                <td class="whitespace-nowrap">{{ $row['date']?->format('d M Y') }}</td>
                                <td>{{ $row['reference'] }}</td>
                                <td>{{ $row['description'] }}</td>
                                <td class="text-right">{{ $row['debit'] ? number_format($row['debit'], 2) : '' }}</td>
                                <td class="text-right">{{ $row['credit'] ? number_format($row['credit'], 2) : '' }}</td>
                                <td class="text-right">{{ number_format($row['balance'], 2) }}</td>
                            </tr>
                        @endforeach
                        <tr class="font-bold border-t-2">
                            <td></td><td></td><td>Closing balance</td>
                            <td class="text-right">{{ number_format($ledger['debit'], 2) }}</td>
                            <td class="text-right">{{ number_format($ledger['credit'], 2) }}</td>
                            <td class="text-right">{{ number_format($ledger['closing'], 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @empty
            <div class="text-center text-gray-500 p-5">No transactions yet.</div>
        @endforelse
    </x-card>
</div>
