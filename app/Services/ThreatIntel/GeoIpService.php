<?php

namespace App\Services\ThreatIntel;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeoIpService
{
    /**
     * @return array{country_code:?string,country:?string,lat:?float,lon:?float}
     */
    public function lookup(string $ip): array
    {
        return Cache::remember("geoip:{$ip}", now()->addHours(12), function () use ($ip): array {
            $url = rtrim(config('services.threatintel.geoip_url', 'http://ip-api.com/json'), '/');
            $response = Http::timeout(8)->get("{$url}/{$ip}", [
                'fields' => 'status,country,countryCode,lat,lon',
            ]);

            if (! $response->successful()) {
                return ['country_code' => null, 'country' => null, 'lat' => null, 'lon' => null];
            }

            /** @var array<string, mixed> $payload */
            $payload = $response->json();
            if (($payload['status'] ?? null) !== 'success') {
                return ['country_code' => null, 'country' => null, 'lat' => null, 'lon' => null];
            }

            return [
                'country_code' => isset($payload['countryCode']) ? strtoupper((string) $payload['countryCode']) : null,
                'country' => isset($payload['country']) ? (string) $payload['country'] : null,
                'lat' => isset($payload['lat']) ? (float) $payload['lat'] : null,
                'lon' => isset($payload['lon']) ? (float) $payload['lon'] : null,
            ];
        });
    }
}
