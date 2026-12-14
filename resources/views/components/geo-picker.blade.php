@props([
    'nationality' => null,
    'province' => 'province_id',
    'city' => 'city_id',
    'live' => false,
    'all' => false,
    'cols' => null,
])
@php
    $mod = $live ? '.live' : '';
    $cities = \App\Support\Lookups::allCities()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'p' => $c->province_id])->values();
    $provinces = \App\Support\Lookups::provinces()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values();
    $nationalities = $nationality ? \App\Support\Lookups::nationalities()->map(fn ($n) => ['id' => $n->id, 'name' => $n->name])->values() : collect();
@endphp
{{-- Nationality / province / city run in the browser (cached lists, search box, no server round trip per click). --}}
<div class="contents" wire:key="geo-{{ $province }}-{{ $city }}"
     x-data="{
        nat: {!! $nationality ? '$wire.entangle(\''.$nationality.'\')' : 'null' !!},
        prov: $wire.entangle('{{ $province }}'){{ $mod }},
        city: $wire.entangle('{{ $city }}'){{ $mod }},
        nationalities: @js($nationalities),
        provinces: @js($provinces),
        allCities: @js($cities),
        get local() { return {{ $nationality ? '(!this.nat || Number(this.nat) === 230)' : 'true' }}; },
        get cities() { return this.prov ? this.allCities.filter(c => String(c.p) === String(this.prov)) : {{ $all ? 'this.allCities' : '[]' }}; },
     }">
    @if($nationality)
        <x-geo-combo :error-key="$nationality" label="Nationality" model="nat" items="nationalities" placeholder="Select Nationality" />
    @endif
    <x-geo-combo :error-key="$province" label="Province" model="prov" items="provinces" disabled="!local"
                 :placeholder="$all ? 'All Provinces' : 'Select Province'" :clearable="$all" after="city = null" />
    <x-geo-combo :error-key="$city" label="City" model="city" items="cities" disabled="!local || (!prov && {{ $all ? 'false' : 'true' }})"
                 :placeholder="$all ? 'All Cities' : 'Select City'" :clearable="$all" />
</div>
