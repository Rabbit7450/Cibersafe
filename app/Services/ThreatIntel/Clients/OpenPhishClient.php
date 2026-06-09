<?php

namespace App\Services\ThreatIntel\Clients;

use App\Services\ThreatIntel\Contracts\ThreatFeedClient;
use App\Services\ThreatIntel\ThreatIntelEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OpenPhishClient implements ThreatFeedClient
{
    public function sourceName(): string
    {
        return 'OpenPhish';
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
        $feedUrl = config('services.threatintel.openphish_url', 'https://openphish.com/feed.txt');
        $response = Http::timeout(20)->get($feedUrl);
        if (! $response->successful()) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($response->body())) ?: [];
        $events = [];
        $count = 0;

        foreach ($lines as $line) {
            if ($line === '' || ! filter_var($line, FILTER_VALIDATE_URL)) {
                continue;
            }
            $count++;
            if ($count > $limit) {
                break;
            }

            $host = parse_url($line, PHP_URL_HOST);
            $ip = (is_string($host) && filter_var($host, FILTER_VALIDATE_IP)) ? $host : null;

            $events[] = new ThreatIntelEvent(
                externalId: sha1($this->sourceName() . '|' . $line),
                sourceName: $this->sourceName(),
                sourceType: $this->sourceType(),
                threatType: 'phishing',
                url: $line,
                ip: $ip,
                countryCode: null,
                description: 'URL reportada por OpenPhish como potencial phishing.',
                confidence: 0.8,
                raw: ['feed_line' => Str::limit($line, 300)],
            );
        }

        return $events;
    }
}
