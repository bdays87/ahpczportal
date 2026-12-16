@php use App\Services\SageItems; @endphp
<div>
    <x-breadcrumbs :items="$breadcrumbs" class="bg-base-300 p-3 rounded-box mt-2" />

    <x-card title="Sage items" subtitle="The Sage item each fee is invoiced under. It must already exist in Sage as a service item. Change it here at any time; nothing needs editing on the Sage server." separator class="mt-5 border border-base-300">
        <x-alert class="alert-info text-sm mb-4" icon="o-information-circle"
            title="How a code is chosen: the most specific one wins. Subscription for a profession, then Subscription, then Everything else. Leave a row empty to fall back to the next one. IT can also set item codes in the connector settings file; a code set here wins unless IT has set PortalCodesFirst to false." />

        @php
            $row = function (string $title, string $kind, ?int $service = null) {
                return ['title' => $title, 'kind' => $kind, 'service' => $service, 'key' => $kind.'|'.($service ?: '')];
            };
            $lines = collect($kinds)->map(fn ($name, $kind) => $row($name, $kind))->values()
                ->merge($services->map(fn ($s) => $row('Service: '.$s->name, 'service', $s->id)));
        @endphp

        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead><tr><th>Fee</th><th>Sage item code</th><th>VAT code</th><th></th></tr></thead>
                <tbody>
                    @foreach($lines as $line)
                        <tr wire:key="item-{{ $line['key'] }}">
                            <td class="font-medium">{{ $line['title'] }}</td>
                            <td><x-input wire:model="edit.{{ $line['key'] }}.code" placeholder="Not set" class="input-sm" /></td>
                            <td><x-input wire:model="edit.{{ $line['key'] }}.tax" placeholder="Same as default" class="input-sm" /></td>
                            <td class="text-right"><x-button label="Save" icon="o-check" class="btn-sm btn-primary" wire:click="save('{{ $line['kind'] }}', {{ $line['service'] ?? 'null' }})" spinner="save" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-xs opacity-60 mt-2">VAT code: the portal charges no VAT, so enter Sage's exempt or zero-rated tax code on "Everything else (default)". It applies to every fee that has no VAT code of its own.</p>
    </x-card>

    <x-card title="Different item for a profession" subtitle="For example, each profession's annual subscription has its own income account in Sage." separator class="mt-5 border border-base-300">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
            <x-select label="Fee" wire:model="overrideKind" option-label="name" option-value="id"
                :options="collect(SageItems::BY_PROFESSION)->map(fn ($k) => ['id' => $k, 'name' => SageItems::KINDS[$k]])->all()" />
            <x-select label="Profession" wire:model="overrideProfession" :options="$professions" option-label="name" option-value="id" placeholder="Choose" />
            <x-input label="Sage item code" wire:model="overrideCode" />
            <x-input label="VAT code" wire:model="overrideTax" placeholder="Optional" />
            <x-button label="Add" icon="o-plus" class="btn-primary" wire:click="addOverride" spinner="addOverride" />
        </div>

        <div class="overflow-x-auto mt-4">
            <table class="table table-sm table-zebra">
                <thead><tr><th>Fee</th><th>Profession</th><th>Item code</th><th>VAT code</th><th></th></tr></thead>
                <tbody>
                    @forelse($overrides as $o)
                        <tr wire:key="override-{{ $o->id }}">
                            <td>{{ SageItems::KINDS[$o->kind] ?? $o->kind }}</td>
                            <td>{{ $o->profession->name ?? '—' }}</td>
                            <td class="font-mono">{{ $o->item_code }}</td>
                            <td>{{ $o->tax_code ?: '—' }}</td>
                            <td class="text-right"><x-button icon="o-trash" class="btn-xs btn-error btn-outline" wire:click="removeOverride({{ $o->id }})" wire:confirm="Remove this code?" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center opacity-60">None. Every profession uses the fee's code above.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <x-card title="Cash accounts for receipts" subtitle="Where each receipt is posted in Sage: the cashbook account and the receipt code. The most specific row wins: the bank the money came through, then currency + how it was paid, then currency, then how it was paid, then Any." separator class="mt-5 border border-base-300">
        @php
            $accountList = collect($cashbook['accounts'] ?? []);
            $codeList = collect($cashbook['codes'] ?? [])->where('isDebit', false)->values();
            $describe = $accountList->mapWithKeys(fn ($a) => [$a['code'] => $a['description']]);
        @endphp
        @if($accountList->isNotEmpty())
            <x-alert class="alert-success text-sm mb-4" icon="o-check-circle"
                title="Sage's cashbook accounts are loaded ({{ $accountList->count() }}, updated {{ \Carbon\Carbon::parse($cashbook['at'])->diffForHumans() }}). Pick one for each currency and way of paying. A paid invoice is not receipted in Sage until a row matches it." />
        @else
            <x-alert class="alert-info text-sm mb-4" icon="o-information-circle"
                title="The list of Sage cashbook accounts has not arrived yet. It is fetched from Sage by the connector (updated connector needed). Until then type the account exactly as Sage lists it, for example 8400/801/086, and the receipt code, usually PM." />
        @endif
        <details class="mb-4 border border-base-300 rounded-box p-3" @if($accountList->isEmpty()) open @endif>
            <summary class="cursor-pointer font-semibold">Load Sage's account list now (no typing)</summary>
            <p class="text-sm opacity-70 mt-2">Open Sage's API page (Swagger), run <span class="font-mono">GET /api/CashbookAccounts</span>, copy the whole response and paste it here. The accounts then appear as a list to pick from.</p>
            <x-textarea wire:model="cashbookPaste" rows="4" class="font-mono text-xs mt-2" placeholder='{ "accounts": [ { "code": "8400/801/086", "description": "First Capital Nostro USD", "isBank": true } ], "transactionCodes": [ ... ] }' />
            <x-button label="Load list" icon="o-arrow-down-tray" class="btn-sm btn-primary mt-2" wire:click="importCashbook" spinner="importCashbook" />
        </details>
        <div class="grid grid-cols-1 md:grid-cols-6 gap-2 items-end">
            <x-select label="Bank" wire:model="cashBank" :options="$banks->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all()" option-label="name" option-value="id" placeholder="Any bank" placeholder-value="" />
            <x-select label="Currency" wire:model="cashCurrency" :options="$currencies->map(fn ($c) => ['id' => $c, 'name' => $c])->all()" option-label="name" option-value="id" placeholder="Any" placeholder-value="" />
            <x-select label="Paid by" wire:model="cashMethod" :options="$methods->map(fn ($m) => ['id' => $m, 'name' => $m])->all()" option-label="name" option-value="id" placeholder="Any" placeholder-value="" />
            @if($accountList->isNotEmpty())
                <x-select label="Sage cash account" wire:model="cashAccount" :options="$accountList->map(fn ($a) => ['id' => $a['code'], 'name' => $a['code'].($a['description'] ? ' - '.$a['description'] : '')])->all()" option-label="name" option-value="id" placeholder="Choose account" placeholder-value="" />
            @else
                <x-input label="Sage cash account" wire:model="cashAccount" placeholder="8400/801/086" />
            @endif
            @if($codeList->isNotEmpty())
                <x-select label="Receipt code" wire:model="cashCode" :options="$codeList->map(fn ($c) => ['id' => $c['code'], 'name' => $c['code'].($c['description'] ? ' - '.$c['description'] : '')])->all()" option-label="name" option-value="id" />
            @else
                <x-input label="Receipt code" wire:model="cashCode" />
            @endif
            <x-button label="Add" icon="o-plus" class="btn-primary" wire:click="addCash" spinner="addCash" />
        </div>

        <div class="overflow-x-auto mt-4">
            <table class="table table-sm table-zebra">
                <thead><tr><th>Bank</th><th>Currency</th><th>Paid by</th><th>Sage account</th><th>Code</th><th></th></tr></thead>
                <tbody>
                    @forelse($cashAccounts as $c)
                        <tr wire:key="cash-{{ $c->id }}">
                            <td>{{ $c->bank->name ?? 'Any' }}</td>
                            <td>{{ $c->currency ?: 'Any' }}</td>
                            <td>{{ $c->method ?: 'Any' }}</td>
                            <td><span class="font-mono">{{ $c->account_code }}</span>@if($describe[$c->account_code] ?? null)<div class="text-xs opacity-70">{{ $describe[$c->account_code] }}</div>@endif</td>
                            <td class="font-mono">{{ $c->transaction_code }}</td>
                            <td class="text-right"><x-button icon="o-trash" class="btn-xs btn-error btn-outline" wire:click="removeCash({{ $c->id }})" wire:confirm="Remove this cash account?" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center opacity-60">None yet. Receipts cannot be posted to Sage until at least one row is added.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
