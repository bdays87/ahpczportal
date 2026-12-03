@php
    use App\Services\CertificateAccess;
    $staffuser = CertificateAccess::isStaff(auth()->user());
    $ok = $cert && $cert->isReleased();
    $st = $ok ? CertificateAccess::status($cert) : null;
    $limited = $ok && ! $staffuser && ! $st['unlimited'];
    $exhausted = $limited && $st['remaining'] < 1;
    $reprints = $exhausted ? \App\Models\Invoice::with('currency')->whereIn('id', \Illuminate\Support\Facades\DB::table('certificate_reprints')
        ->where('certificate_type', CertificateAccess::typeOf($cert))->where('certificate_id', $cert->id)->pluck('invoice_id'))
        ->whereIn('status', ['PENDING', 'AWAITING'])->get() : collect();
@endphp
@if (! $cert)
    <span class="text-xs opacity-60">Not available</span>
@elseif (! $ok)
    <x-badge value="Awaiting Council approval to download" class="badge-warning" />
@else
    <div class="text-right">
        <x-button icon="o-arrow-down-tray" :label="$exhausted ? 'Download (reprint fee applies)' : 'Download'" class="{{ $exhausted ? 'btn-warning' : 'btn-outline' }} btn-sm" spinner wire:click="{{ $method }}({{ $cert->id }})" />
        @if ($limited)
            <div class="text-xs opacity-70 mt-1">{{ $st['remaining'] }} of {{ $st['allowed'] }} downloads left</div>
        @endif
        @foreach ($reprints as $invoice)
            <div class="mt-2 rounded border border-warning p-2 text-left text-sm" wire:key="reprint-{{ $invoice->id }}">
                <div class="font-medium">Reprint fee {{ $invoice->currency?->name }} {{ number_format($invoice->amount, 2) }} ({{ $invoice->invoice_number }})</div>
                @if ($invoice->status === 'AWAITING')
                    <div class="text-xs opacity-70">Proof of payment sent. Waiting for finance to confirm it.</div>
                @else
                    <div class="flex flex-wrap gap-2 mt-1">
                        <livewire:admin.components.receipts :invoice="$invoice" :key="'rp-settle-'.$invoice->id" />
                        <livewire:admin.components.attachpop :invoice="$invoice" :key="'rp-pop-'.$invoice->id" />
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
