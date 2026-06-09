<?php

namespace App\Services\Enrichment;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ThreatIntelService
{
    /**
     * Check simple IOC match against configured feeds (IP/domain hashes).
     * For MVP this downloads configured feeds (if any) and caches them.
     *
     * @param string $value
     * @return array{matched:bool, source:?string}
     */
    public static function check(string $value): array
    {
        $feeds = array_filter(array_map('trim', config('enrichment.threat_feeds', [])));
        foreach ($feeds as $feed) {
            $cacheKey = 'enr_feed_' . md5($feed);
            $items = Cache::remember($cacheKey, 3600, function () use ($feed) {
                try {
                    $resp = Http::timeout(8)->get($feed);
                    if ($resp->ok()) {
                        $json = $resp->json();
                        if (is_array($json)) {
                            return array_map('strval', $json);
                        }
                        // if plain text list
                        return array_filter(array_map('trim', explode("\n", (string) $resp->body())));
                    }
                } catch (\Throwable $e) {
                    Log::warning('ThreatIntelService feed fetch failed: ' . $e->getMessage());
                }
                return [];
            });

            if (!empty($items)) {
                if (in_array($value, $items, true)) {
                    return ['matched' => true, 'source' => $feed];
                }
            }
        }

        return ['matched' => false, 'source' => null];
    }
}
