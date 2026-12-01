<table class="head">
    <tr>
        @if($logo ?? null)
            <td style="width:70px;"><img src="{{ $logo }}" style="height:56px;"></td>
        @endif
        <td>
            <div class="org">{{ config('app.title') }}</div>
            @php
                $postal = collect([config('app.document_address'), config('app.document_po_box')])->filter()->implode(' · ');
                $contact = collect(['Tel' => config('app.phone'), 'Email' => config('app.email')])->filter()
                    ->map(fn ($value, $label) => $label.': '.$value)->implode(' · ');
            @endphp
            @if($postal)<div class="sub">{{ $postal }}</div>@endif
            @if($contact)<div class="sub">{{ $contact }}</div>@endif
            <div class="sub">{{ config('app.url') }}</div>
        </td>
        <td style="width:30%;">
            <div class="doc">{{ $document }}</div>
            <div class="sub right">{{ $reference }}</div>
        </td>
    </tr>
</table>
