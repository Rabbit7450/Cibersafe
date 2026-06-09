<?php

namespace App\Services\Enrichment;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class GeoIpService
{
    public static function lookup(string $ip): array
    {
        // If maxmind/geoip2 is available, prefer local lookup (not implemented here).
        if (class_exists('\GeoIp2\Database\Reader')) {
            try {
                $dbPath = config('enrichment.maxmind_db_path');
                if ($dbPath && file_exists($dbPath)) {
                    $reader = new \GeoIp2\Database\Reader($dbPath);
                    $rec = $reader->city($ip);
                    return [
                        'country' => $rec->country->isoCode ?? null,
                        'city' => $rec->city->name ?? null,
                        'latitude' => $rec->location->latitude ?? null,
                        'longitude' => $rec->location->longitude ?? null,
                        'asn' => $rec->traits->autonomousSystemNumber ?? null,
                        'org' => $rec->traits->autonomousSystemOrganization ?? null,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('GeoIpService maxmind lookup failed: ' . $e->getMessage());
            }
        }

        // Fallback to ipinfo.io if configured
        $provider = config('enrichment.geoip_provider', 'ipinfo');
        if ($provider === 'ipinfo') {
            $endpoint = rtrim(config('enrichment.ipinfo.endpoint', 'https://ipinfo.io'), '/');
            $token = config('enrichment.ipinfo.token');
            try {
                $url = $endpoint . '/' . $ip . '/json';
                if ($token) {
                    $url .= '?token=' . $token;
                }
                $resp = Http::timeout(5)->get($url);
                if ($resp->ok()) {
                    $data = $resp->json();
                    [$lat, $lon] = isset($data['loc']) ? explode(',', $data['loc']) : [null, null];
                    return [
                        'country' => $data['country'] ?? null,
                        'city' => $data['city'] ?? null,
                        'latitude' => $lat,
                        'longitude' => $lon,
                        'org' => $data['org'] ?? null,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('GeoIpService ipinfo lookup failed: ' . $e->getMessage());
            }
        }

        return ['country' => null, 'city' => null, 'latitude' => null, 'longitude' => null];
    }
}
