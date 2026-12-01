@extends('pdf.finance.layout')

@section('title', $title)

@section('content')
    @php
        $logo = \App\Services\FinanceDocuments::logo();
    @endphp
    @include('pdf.finance.header', ['document' => $title, 'reference' => $period, 'logo' => $logo])

    @if(count($totals))
    <table style="margin-bottom:10px; width:auto;">
        <tr>
            @foreach($totals as $currency => $total)
                <td class="box" style="padding-right:24px; vertical-align:top;">
                    <div class="label">Total {{ $currency }} ({{ $total['count'] }} {{ \Illuminate\Support\Str::plural('record', $total['count']) }})</div>
                    <div style="font-size:14px; font-weight:bold;">{{ number_format($total['total'], 2) }}</div>
                    @foreach($total['breakdown'] as $method => $amount)
                        <div class="sub">{{ $method }}: {{ number_format($amount, 2) }}</div>
                    @endforeach
                </td>
                <td style="width:8px;"></td>
            @endforeach
        </tr>
    </table>
    @endif

    <table class="grid" style="font-size:8px;">
        <thead>
            <tr>
                @foreach($columns as $i => $column)
                    <th @class(['right' => in_array($i, $money)])>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr @class(['alt' => $loop->odd])>
                    @foreach($row['cells'] as $i => $cell)
                        <td @class(['right' => in_array($i, $money), 'nowrap' => $i === 0 || in_array($i, $money)])>{{ in_array($i, $money) ? number_format((float) $cell, 2) : $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}">No records for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
