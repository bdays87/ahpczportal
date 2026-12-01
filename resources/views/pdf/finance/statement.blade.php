@extends('pdf.finance.layout')

@section('title', 'Customer statement')

@section('content')
    @php
        $logo = \App\Services\FinanceDocuments::logo();
        $period = ($from ? $from->format('d M Y') : 'Beginning').' to '.$to->format('d M Y');
    @endphp
    @include('pdf.finance.header', ['document' => 'Statement', 'reference' => $period, 'logo' => $logo])

    <table style="margin-bottom:12px;">
        <tr>
            <td class="box" style="width:58%; vertical-align:top;">
                <div class="label">Statement for</div>
                <div style="font-size:13px; font-weight:bold;">{{ $name }}</div>
                <div>Registration no: {{ $regnumbers ?: '—' }}</div>
                <div>{{ $customer->email }}</div>
                <div>{{ $customer->phone }}</div>
            </td>
            <td style="width:2%;"></td>
            <td class="box" style="vertical-align:top;">
                <div class="label">Balance at {{ $to->format('d M Y') }}</div>
                @forelse($currencies as $currency => $ledger)
                    <div style="font-size:14px; font-weight:bold;">{{ $currency }} {{ number_format(abs($ledger['closing']), 2) }}
                        <span style="font-size:9px; font-weight:normal;">{{ $ledger['closing'] > 0 ? 'due' : ($ledger['closing'] < 0 ? 'in credit' : 'settled') }}</span>
                    </div>
                @empty
                    <div>No transactions</div>
                @endforelse
            </td>
        </tr>
    </table>

    @foreach($currencies as $currency => $ledger)
        <h3 style="margin:12px 0 4px; color:#14532d; font-size:11px;">{{ $currency }} account</h3>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:62px;">Date</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th class="right" style="width:62px;">Debit</th>
                    <th class="right" style="width:62px;">Credit</th>
                    <th class="right" style="width:68px;">Balance</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td></td><td></td><td><i>Opening balance</i></td><td></td><td></td>
                    <td class="right">{{ number_format($ledger['opening'], 2) }}</td>
                </tr>
                @foreach($ledger['rows'] as $row)
                    <tr @class(['alt' => $loop->odd])>
                        <td class="nowrap">{{ $row['date']?->format('d M Y') }}</td>
                        <td>{{ $row['reference'] }}</td>
                        <td>{{ $row['description'] }}</td>
                        <td class="right">{{ $row['debit'] ? number_format($row['debit'], 2) : '' }}</td>
                        <td class="right">{{ $row['credit'] ? number_format($row['credit'], 2) : '' }}</td>
                        <td class="right">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td></td><td></td><td>Closing balance</td>
                    <td class="right">{{ number_format($ledger['debit'], 2) }}</td>
                    <td class="right">{{ number_format($ledger['credit'], 2) }}</td>
                    <td class="right">{{ number_format($ledger['closing'], 2) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <p class="sub" style="margin-top:14px;">A positive balance is an amount due. A negative balance is money held on your account.</p>
@endsection
