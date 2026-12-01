@extends('pdf.finance.layout')

@section('title', 'Statement of account')

@section('content')
    @php
        $logo = \App\Services\FinanceDocuments::logo();
    @endphp
    @include('pdf.finance.header', ['document' => 'Statement', 'reference' => 'Printed '.now()->format('d M Y'), 'logo' => $logo])

    <table style="margin-bottom:12px;">
        <tr>
            <td class="box">
                <div class="label">Statement for</div>
                <div style="font-size:13px; font-weight:bold;">{{ $name }}</div>
                <div>Registration no: {{ $regnumbers ?: '—' }}</div>
                <div>{{ $customer->email }}</div>
                <div>{{ $customer->phone }}</div>
            </td>
        </tr>
    </table>

    @foreach($accounts as $account)
        <h3 style="margin:14px 0 4px; color:#14532d; font-size:11px;">Account {{ $account->sage_customer_code }}</h3>

        @if($account->as_of_date)
            <table style="margin-bottom:8px;">
                <tr>
                    <td class="box">
                        <div class="label">Balance {{ $account->current_balance > 0 ? 'due' : ($account->current_balance < 0 ? 'in credit' : '') }}</div>
                        <div style="font-size:13px; font-weight:bold;">{{ number_format(abs($account->current_balance), 2) }}</div>
                    </td>
                    <td class="box"><div class="label">0–30 days</div>{{ number_format($account->current, 2) }}</td>
                    <td class="box"><div class="label">31–60 days</div>{{ number_format($account->days_30, 2) }}</td>
                    <td class="box"><div class="label">61–90 days</div>{{ number_format($account->days_60, 2) }}</td>
                    <td class="box"><div class="label">Over 90 days</div>{{ number_format($account->days_90_plus, 2) }}</td>
                </tr>
            </table>
            <div class="sub" style="margin-bottom:6px;">Balance as at {{ $account->as_of_date->format('d M Y H:i') }}</div>
        @endif

        @if($account->transactions_synced_at)
            <div class="sub" style="margin-bottom:4px;">Transactions from {{ $account->transactions_from?->format('d M Y') }} to {{ $account->transactions_to?->format('d M Y') }}</div>
            <table class="grid">
                <thead>
                    <tr>
                        <th style="width:62px;">Date</th>
                        <th>Reference</th>
                        <th>Description</th>
                        <th class="right" style="width:60px;">Debit</th>
                        <th class="right" style="width:60px;">Credit</th>
                        <th class="right" style="width:68px;">Outstanding</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($account->transactions ?? [] as $line)
                        <tr @class(['alt' => $loop->odd])>
                            <td class="nowrap">{{ $line['date'] ? \Illuminate\Support\Carbon::parse($line['date'])->format('d M Y') : '' }}</td>
                            <td>{{ $line['reference'] }}</td>
                            <td>{{ $line['description'] ?: $line['type'] }}@if($line['description'] && $line['type'])<div class="sub">{{ $line['type'] }}</div>@endif</td>
                            <td class="right">{{ $line['debit'] ? number_format($line['debit'], 2) : '' }}</td>
                            <td class="right">{{ $line['credit'] ? number_format($line['credit'], 2) : '' }}</td>
                            <td class="right">{{ $line['outstanding'] ? number_format($line['outstanding'], 2) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No transactions in this period.</td></tr>
                    @endforelse
                    @if(count($account->transactions ?? []))
                        <tr class="total">
                            <td></td><td></td><td>Total for the period</td>
                            <td class="right">{{ number_format(array_sum(array_column($account->transactions, 'debit')), 2) }}</td>
                            <td class="right">{{ number_format(array_sum(array_column($account->transactions, 'credit')), 2) }}</td>
                            <td></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endif
    @endforeach

    <p class="sub" style="margin-top:14px;">Figures are taken from the council's accounts system (Sage) and are shown in its base currency. Please contact the accounts office about any item you do not recognise.</p>
@endsection
