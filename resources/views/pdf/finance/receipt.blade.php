@extends('pdf.finance.layout')

@section('title', 'Receipt')

@section('content')
    @php
        $logo = \App\Services\FinanceDocuments::logo();
    @endphp
    @foreach($receipts as $r)
        <div @class(['break' => ! $loop->last])>
            @include('pdf.finance.header', ['document' => 'Official Receipt', 'reference' => 'No. '.$r['receipt']->receipt_number, 'logo' => $logo])

            <table style="margin-bottom:14px;">
                <tr>
                    <td class="box" style="width:58%; vertical-align:top;">
                        <div class="label">Received from</div>
                        <div style="font-size:13px; font-weight:bold;">{{ $r['name'] }}</div>
                        <div>Registration no: {{ $r['regnumbers'] ?: '—' }}</div>
                        <div>{{ $r['customer']->email ?? '' }}</div>
                        <div>{{ $r['customer']->phone ?? '' }}</div>
                    </td>
                    <td style="width:2%;"></td>
                    <td class="box" style="vertical-align:top;">
                        <div class="label">Receipt date</div>
                        <div style="font-weight:bold;">{{ $r['receipt']->created_at?->format('d F Y') }}</div>
                        <div class="label" style="margin-top:6px;">Payment method</div>
                        <div>{{ $r['method'] ?: '—' }}</div>
                        @if($r['reference'])
                            <div class="label" style="margin-top:6px;">Payment reference</div>
                            <div>{{ $r['reference'] }}</div>
                        @endif
                    </td>
                </tr>
            </table>

            <div style="background:#14532d; color:#ffffff; padding:12px 14px;">
                <div style="font-size:8px; text-transform:uppercase;">Amount received</div>
                <div style="font-size:22px; font-weight:bold;">{{ $r['currency'] }} {{ number_format($r['amount'], 2) }}</div>
                <div style="font-size:10px;">{{ ucfirst($r['words']) }}</div>
            </div>

            <table class="grid" style="margin-top:14px;">
                <tr>
                    <th>Being payment for</th>
                    <th>Invoice</th>
                    <th class="right">Invoice amount</th>
                    <th class="right">Paid to date</th>
                    <th class="right">Balance</th>
                </tr>
                <tr>
                    <td>{{ $r['invoice']->description ?: 'Services' }}</td>
                    <td>{{ $r['invoice']->invoice_number }}</td>
                    <td class="right">{{ $r['invoice']->currency->name ?? '' }} {{ number_format((float) $r['invoice']->amount, 2) }}</td>
                    <td class="right">{{ number_format($r['paidtodate'], 2) }}</td>
                    <td class="right">{{ number_format($r['balance'], 2) }}</td>
                </tr>
            </table>
            @if($r['converted'] !== null)
                <p class="sub">
                    Paid in {{ $r['currency'] }} at an exchange rate of {{ $r['rate'] }}:
                    equals {{ $r['invoice']->currency->name ?? '' }} {{ number_format($r['converted'], 2) }}.
                </p>
            @endif

            <table style="margin-top:46px;">
                <tr>
                    <td style="width:45%; border-top:1px solid #374151; padding-top:4px;">
                        Issued by: {{ $r['issuedby'] ?: '—' }}
                    </td>
                    <td style="width:10%;"></td>
                    <td style="border-top:1px solid #374151; padding-top:4px;">Signature and official stamp</td>
                </tr>
            </table>
        </div>
    @endforeach
@endsection
