<?php

namespace App\Services\ThreatIntel\Clients;

use App\Services\ThreatIntel\Contracts\ThreatFeedClient;
use App\Services\ThreatIntel\ThreatIntelEvent;
use Illuminate\Support\Facades\Http;

class UrlhausClient implements ThreatFeedClient
{
    public function sourceName(): string
    {
        return 'URLhaus';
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
        $feedUrl = config(
            'services.threatintel.urlhaus_csv',
            'https://urlhaus.abuse.ch/downloads/csv_recent/'
        );

        $response = Http::timeout(25)->get($feedUrl);
        if (! $response->successful()) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($response->body())) ?: [];
        $events = [];
        $count = 0;

        foreach ($lines as $line) {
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

            $count++;
            if ($count > $limit) {
                break;
            }

            $externalId = (string) ($row[0] ?? sha1($this->sourceName() . '|' . $url));
            $threatType = (string) ($row[5] ?? 'malware');

            $events[] = new ThreatIntelEvent(
                externalId: $externalId,
                sourceName: $this->sourceName(),
                sourceType: $this->sourceType(),
                threatType: $threatType !== '' ? $threatType : 'malware',
                url: $url,
                ip: null,
                countryCode: null,
                description: 'IOC reportado por URLhaus (abuse.ch).',
                confidence: 0.85,
                raw: [
                    'date_added' => $row[1] ?? null,
                    'status' => $row[3] ?? null,
                    'tags' => $row[6] ?? null,
                    'reporter' => $row[7] ?? null,
                ],
            );
        }

        return $events;
    }
}
