<table class="head">
    <tr>
        @if($logo ?? null)
            <td style="width:70px;"><img src="{{ $logo }}" style="height:56px;"></td>
        @endif
        <td>
            <div class="org">{{ config('app.title') }}</div>
            <div class="sub">{{ config('app.url') }}</div>
        </td>
        <td style="width:34%;">
            <div class="doc">{{ $document }}</div>
            <div class="sub right">{{ $reference }}</div>
        </td>
    </tr>
</table>
