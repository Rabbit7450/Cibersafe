<?php

namespace App\Services\ThreatIntel\Clients;

use App\Services\ThreatIntel\BoliviaFilterService;
use App\Services\ThreatIntel\Contracts\ThreatFeedClient;
use App\Services\ThreatIntel\GeoIpService;
use App\Services\ThreatIntel\HostResolverService;
use App\Services\ThreatIntel\ThreatIntelEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Escanea feeds web completos (OpenPhish + URLhaus) y devuelve solo IOCs
 * relacionados con Bolivia (.bo, menciones, geolocalización BO).
 */
class BoliviaOsintClient implements ThreatFeedClient
{
    public function sourceName(): string
    {
        return 'OSINT Bolivia (web)';
    }

    public function sourceType(): string
    {
        return 'osint';
    }

    /**
     * @return array<ThreatIntelEvent>
     */
    public function fetchEvents(int $limit = 200): array
    {
        $limit = max(1, $limit);
        $maxScanLines = max(5000, (int) config('services.threatintel.bolivia_scan_max_lines', 20000));
        $maxGeoLookups = max(10, (int) config('services.threatintel.bolivia_geo_lookup_budget', 80));

        $events = [];
        $seenUrls = [];

        foreach ($this->scanOpenPhish($maxScanLines) as $event) {
            if (isset($seenUrls[$event->url])) {
                continue;
            }
            $seenUrls[$event->url] = true;
            $events[] = $event;
            if (count($events) >= $limit) {
                return $events;
            }
        }

        foreach ($this->scanUrlhaus($maxScanLines) as $event) {
            if (isset($seenUrls[$event->url])) {
                continue;
            }
            $seenUrls[$event->url] = true;
            $events[] = $event;
            if (count($events) >= $limit) {
                return $events;
            }
        }

        if (count($events) < $limit) {
            $remaining = $limit - count($events);
            foreach ($this->discoverByGeoBolivia($maxScanLines, $maxGeoLookups, $seenUrls) as $event) {
                $events[] = $event;
                if (count($events) >= $limit) {
                    break;
                }
                if (--$remaining <= 0) {
                    break;
                }
            }
        }

        return $events;
    }

    /**
     * @return \Generator<int, ThreatIntelEvent>
     */
    private function scanOpenPhish(int $maxScanLines): \Generator
    {
        $feedUrl = config('services.threatintel.openphish_url', 'https://openphish.com/feed.txt');
        $response = Http::timeout(30)->get($feedUrl);
        if (! $response->successful()) {
            return;
        }

        $filter = app(BoliviaFilterService::class);
        $lines = preg_split('/\r\n|\r|\n/', trim($response->body())) ?: [];
        $scanned = 0;

        foreach ($lines as $line) {
            if ($scanned++ >= $maxScanLines) {
                break;
            }
            if ($line === '' || ! filter_var($line, FILTER_VALIDATE_URL)) {
                continue;
            }

            $host = parse_url($line, PHP_URL_HOST);
            $ip = (is_string($host) && filter_var($host, FILTER_VALIDATE_IP)) ? $host : null;

            $event = new ThreatIntelEvent(
                externalId: sha1('OpenPhish|'.$line),
                sourceName: $this->sourceName(),
                sourceType: $this->sourceType(),
                threatType: 'phishing',
                url: $line,
                ip: $ip,
                countryCode: null,
                description: 'URL de phishing (OpenPhish) con indicio de relación con Bolivia.',
                confidence: 0.8,
                raw: ['origin' => 'OpenPhish', 'feed_line' => Str::limit($line, 300)],
            );

            if ($filter->isBoliviaRelated($event, [])) {
                yield $event;
            }
        }
    }

    /**
     * @return \Generator<int, ThreatIntelEvent>
     */
    private function scanUrlhaus(int $maxScanLines): \Generator
    {
        $feedUrl = config(
            'services.threatintel.urlhaus_csv',
            'https://urlhaus.abuse.ch/downloads/csv_recent/'
        );

        $response = Http::timeout(35)->get($feedUrl);
        if (! $response->successful()) {
            return;
        }

        $filter = app(BoliviaFilterService::class);
        $lines = preg_split('/\r\n|\r|\n/', trim($response->body())) ?: [];
        $scanned = 0;

        foreach ($lines as $line) {
            if ($scanned++ >= $maxScanLines) {
                break;
            }
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $row = str_getcsv($line);
            if (! is_array($row) || count($row) < 8) {
                continue;
            }

            $url = $row[2] ?? null;
            if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $event = new ThreatIntelEvent(
                externalId: (string) ($row[0] ?? sha1('URLhaus|'.$url)),
                sourceName: $this->sourceName(),
                sourceType: $this->sourceType(),
                threatType: (string) ($row[5] ?? 'malware') ?: 'malware',
                url: $url,
                ip: null,
                countryCode: null,
                description: 'IOC de URLhaus con indicio de relación con Bolivia.',
                confidence: 0.85,
                raw: [
                    'origin' => 'URLhaus',
                    'date_added' => $row[1] ?? null,
                    'status' => $row[3] ?? null,
                    'tags' => $row[6] ?? null,
                    'reporter' => $row[7] ?? null,
                ],
            );

            if ($filter->isBoliviaRelated($event, [])) {
                yield $event;
            }
        }
    }

    /**
     * Resuelve hostnames y geolocaliza para encontrar infraestructura alojada en Bolivia.
     *
     * @param array<string, true> $seenUrls
     * @return \Generator<int, ThreatIntelEvent>
     */
    private function discoverByGeoBolivia(int $maxScanLines, int $maxGeoLookups, array $seenUrls): \Generator
    {
        $feedUrl = config('services.threatintel.openphish_url', 'https://openphish.com/feed.txt');
        $response = Http::timeout(30)->get($feedUrl);
        if (! $response->successful()) {
            return;
        }

        $filter = app(BoliviaFilterService::class);
        $resolver = app(HostResolverService::class);
        $geoIp = app(GeoIpService::class);
        $lines = preg_split('/\r\n|\r|\n/', trim($response->body())) ?: [];
        $scanned = 0;
        $lookups = 0;

        foreach ($lines as $line) {
            if ($scanned++ >= $maxScanLines || $lookups >= $maxGeoLookups) {
                break;
            }
            if ($line === '' || ! filter_var($line, FILTER_VALIDATE_URL) || isset($seenUrls[$line])) {
                continue;
            }

            $ip = $resolver->resolveFromUrl($line);
            if ($ip === null) {
                continue;
            }

            $lookups++;
            $geo = $geoIp->lookup($ip);

            $event = new ThreatIntelEvent(
                externalId: sha1('GeoBO|'.$line),
                sourceName: $this->sourceName(),
                sourceType: $this->sourceType(),
                threatType: 'phishing',
                url: $line,
                ip: $ip,
                countryCode: $geo['country_code'] ?? null,
                description: 'IOC web geolocalizado en Bolivia (resolución DNS + GeoIP).',
                confidence: 0.75,
                raw: ['origin' => 'OpenPhish+GeoIP', 'resolved_ip' => $ip, 'geo' => $geo],
            );

            if ($filter->isBoliviaRelated($event, $geo)) {
                $seenUrls[$line] = true;
                yield $event;
            }
        }
    }
}
