<?php

namespace App\Services\Tracking;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Town and country of an IP address, from the service named in GEOIP_URL (off when that is empty). */
class Location
{
    public static function isPrivate(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** @return array{city:?string,region:?string,country:?string,isp:?string,latitude:?float,longitude:?float}|null */
    public static function lookup(?string $ip): ?array
    {
        $url = (string) config('tracking.geoip_url');
        if ($url === '' || ! filter_var($ip, FILTER_VALIDATE_IP) || self::isPrivate($ip)) {
            return null;
        }

        try {
            if ($cached = Cache::get('geoip:'.$ip)) {
                return $cached;
            }
            $data = Http::timeout(3)->acceptJson()->get(str_replace('{ip}', rawurlencode($ip), $url))->throw()->json();
            if (! is_array($data) || ($data['success'] ?? true) === false) {
                return null;
            }
            $text = fn (...$keys) => collect($keys)->map(fn ($k) => data_get($data, $k))->first(fn ($v) => is_string($v) && $v !== '');
            $number = fn (...$keys) => collect($keys)->map(fn ($k) => data_get($data, $k))->first(fn ($v) => is_numeric($v));
            $result = [
                'city' => $text('city'),
                'region' => $text('region', 'regionName'),
                'country' => $text('country_name', 'country'),
                'isp' => $text('connection.isp', 'isp', 'org'),
                'latitude' => $number('latitude', 'lat'),
                'longitude' => $number('longitude', 'lon'),
            ];
            Cache::put('geoip:'.$ip, $result, now()->addDays(14));

            return $result;
        } catch (\Throwable $e) {
            Log::warning('Location lookup failed: '.$e->getMessage());

            return null;
        }
    }
}
