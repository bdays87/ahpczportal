<?php

namespace App\Support;

use App\Models\City;
use App\Models\Nationality;
use App\Models\Province;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Small, cached option lists for the country / province / city pickers.
 * They change rarely, so every page render reads them from the cache instead of the database,
 * and a city list is only ever the cities of the province picked, never all of them.
 */
class Lookups
{
    private const KEYS = ['lookups.provinces', 'lookups.cities', 'lookups.nationalities'];

    private const TTL = 86400;

    public static function provinces(): Collection
    {
        return Cache::remember('lookups.provinces', self::TTL, fn () => Province::orderBy('name')->get(['id', 'name']));
    }

    /** Cities of one province (empty until a province is chosen). */
    public static function cities($provinceId): Collection
    {
        if (! $provinceId) {
            return collect();
        }

        return self::allCities()->where('province_id', (int) $provinceId)->values();
    }

    public static function nationalities(): Collection
    {
        return Cache::remember('lookups.nationalities', self::TTL, fn () => Nationality::query()
            ->orderByRaw("CASE WHEN name = 'Zimbabwe' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'name']));
    }

    public static function allCities(): Collection
    {
        return Cache::remember('lookups.cities', self::TTL, fn () => City::orderBy('name')->get(['id', 'name', 'province_id']));
    }

    public static function flush(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($key);
        }
    }
}
