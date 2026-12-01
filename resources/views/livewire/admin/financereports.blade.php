<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card class="mt-4 border border-gray-200">
        <div class="flex flex-wrap gap-2">
            @foreach(\App\Services\FinanceDocuments::REPORTS + ['statements' => 'Customer statements'] as $key => $label)
                <x-button label="{{ $label }}" class="btn-sm {{ $tab === $key ? 'btn-primary' : 'btn-outline' }}" wire:click="setTab('{{ $key }}')" />
            @endforeach
        </div>

        @if($tab === 'statements')
            <div class="mt-4">
                <x-input label="Find the customer" placeholder="Name or registration number (at least 2 characters)"
                    wire:model.live.debounce.400ms="customersearch" icon="o-magnifying-glass" />
            </div>
            <div class="overflow-x-auto mt-3">
                <table class="table table-zebra">
                    <thead><tr><th>Name</th><th>Registration no.</th><th></th></tr></thead>
                    <tbody>
                        @forelse($customers as $customer)
                            <tr wire:key="c-{{ $customer->id }}">
                                <td>{{ trim($customer->name.' '.$customer->surname) }}</td>
                                <td>{{ $customer->customerprofessions->pluck('registrationnumber')->filter()->unique()->implode(', ') ?: ($customer->regnumber ?: '—') }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <x-button label="Statement PDF" icon="o-document-arrow-down" class="btn-xs btn-primary"
                                        link="{{ route('finance.statement', [$customer->id, 'pdf']) }}" no-wire-navigate />
                                    <x-button label="Excel" icon="o-table-cells" class="btn-xs btn-outline"
                                        link="{{ route('finance.statement', [$customer->id, 'csv']) }}" no-wire-navigate />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-gray-500 p-5">{{ mb_strlen(trim($customersearch)) >= 2 ? 'No customer found.' : 'Search for a customer to get their statement.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mt-4">
                <x-input label="From" type="date" wire:model.live="from" />
                <x-input label="To" type="date" wire:model.live="to" />
                <div class="md:col-span-2">
                    <x-input label="Search" placeholder="Name, registration, invoice or receipt number" wire:model.live.debounce.400ms="search" icon="o-magnifying-glass" />
                </div>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-3 mt-4">
                <div class="flex flex-wrap gap-3">
                    @forelse($report['totals'] as $currency => $total)
                        <div class="border border-gray-200 rounded-lg px-4 py-2">
                            <div class="text-xs text-gray-500">Total {{ $currency }} · {{ $total['count'] }} records</div>
                            <div class="text-2xl font-bold text-green-700">{{ number_format($total['total'], 2) }}</div>
                            @foreach($total['breakdown'] as $method => $amount)
                                <div class="text-xs text-gray-500">{{ $method }}: {{ number_format($amount, 2) }}</div>
                            @endforeach
                        </div>
                    @empty
                        <div class="text-sm text-gray-500">Nothing in this period.</div>
                    @endforelse
                </div>
                <div class="flex gap-2">
                    @if($pdfallowed)
                        <x-button label="Download PDF" icon="o-document-arrow-down" class="btn-sm btn-primary"
                            :link="route('finance.report.download', ['type' => $tab, 'format' => 'pdf'] + $query)" no-wire-navigate />
                    @else
                        <span class="text-xs text-amber-700 self-center">Too many rows for PDF: shorten the period.</span>
                    @endif
                    <x-button label="Download Excel" icon="o-table-cells" class="btn-sm btn-outline"
                        :link="route('finance.report.download', ['type' => $tab, 'format' => 'csv'] + $query)" no-wire-navigate />
                </div>
            </div>

            <div class="overflow-x-auto mt-3">
                <table class="table table-zebra table-sm">
                    <thead>
                        <tr>
                            @foreach($report['columns'] as $i => $column)
                                <th @class(['text-right' => in_array($i, $report['money'])])>{{ $column }}</th>
                            @endforeach
                            @if($tab === 'receipts')<th></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($page as $row)
                            <tr wire:key="{{ $tab }}-{{ $row['id'] }}">
                                @foreach($row['cells'] as $i => $cell)
                                    <td @class(['text-right whitespace-nowrap' => in_array($i, $report['money'])])>{{ in_array($i, $report['money']) ? number_format((float) $cell, 2) : $cell }}</td>
                                @endforeach
                                @if($tab === 'receipts')
                                    <td><x-button icon="o-document-arrow-down" class="btn-xs btn-outline" tooltip-left="Download receipt"
                                        link="{{ route('finance.receipt.pdf', $row['id']) }}" no-wire-navigate /></td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['columns']) + 1 }}" class="text-center text-gray-500 p-5">No records for this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $page->links() }}</div>
        @endif
    </x-card>
</div>
