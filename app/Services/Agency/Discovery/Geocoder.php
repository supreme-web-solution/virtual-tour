<?php

namespace App\Services\Agency\Discovery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Turns a place, address or ZIP into a point on the map, using OpenStreetMap's
 * free search. Only the text typed into the search is sent, and answers are
 * remembered because the service asks for gentle use.
 */
class Geocoder
{
    /**
     * @return array{lat: float, lng: float}|null null when the place is not found or the service is away
     */
    public function locate(string $place): ?array
    {
        $key = 'geocode:'.sha1(mb_strtolower(trim($place)));

        $cached = Cache::get($key);

        if (is_array($cached) && is_float($cached['lat'] ?? null) && is_float($cached['lng'] ?? null)) {
            return ['lat' => $cached['lat'], 'lng' => $cached['lng']];
        }

        try {
            $first = Http::withUserAgent(config('app.name').' place lookup')
                ->acceptJson()
                ->timeout(8)
                ->get((string) config('services.geocoder.url'), ['q' => $place, 'format' => 'jsonv2', 'limit' => 1])
                ->throw()
                ->json('0');
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if (! is_numeric($first['lat'] ?? null) || ! is_numeric($first['lon'] ?? null)) {
            return null;
        }

        $point = ['lat' => (float) $first['lat'], 'lng' => (float) $first['lon']];
        Cache::put($key, $point, now()->addDays(30));

        return $point;
    }

    /**
     * Straight-line distance between two points, in miles.
     */
    public static function miles(float $lat, float $lng, float $toLat, float $toLng): float
    {
        $a = sin(deg2rad($toLat - $lat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($toLat)) * sin(deg2rad($toLng - $lng) / 2) ** 2;

        return 3958.8 * 2 * asin(min(1, sqrt($a)));
    }
}
