<?php

namespace App\Services\ThreatIntel;

use Illuminate\Support\Facades\Cache;

class HostResolverService
{
    /**
     * Resuelve un hostname o IP a una dirección IPv4/IPv6 utilizable.
     */
    public function resolveHost(string $host): ?string
    {
        $host = trim(strtolower($host));
        if ($host === '') {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        return Cache::remember("dns:resolve:{$host}", now()->addHours(6), function () use ($host): ?string {
            $resolved = @gethostbyname($host);
            if (! is_string($resolved) || $resolved === $host) {
                return null;
            }

            return filter_var($resolved, FILTER_VALIDATE_IP) ? $resolved : null;
        });
    }

    public function resolveFromUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        return $this->resolveHost($host);
    }
}
