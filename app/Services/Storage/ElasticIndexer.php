<?php

namespace App\Services\Storage;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ElasticIndexer
{
    public static function index(array $document, ?string $index = null): bool
    {
        $cfg = config('storage.elastic');
        $host = rtrim($cfg['host'] ?? 'http://localhost:9200', '/');
        $indexName = $index ?: ($cfg['index'] ?? 'ciber-events');
        $url = $host . '/' . $indexName . '/_doc';

        try {
            $client = Http::timeout($cfg['timeout'] ?? 10);
            if (!empty($cfg['user']) && !empty($cfg['pass'])) {
                $client = $client->withBasicAuth($cfg['user'], $cfg['pass']);
            }

            $resp = $client->post($url, $document);
            if ($resp->successful()) {
                return true;
            }

            Log::error('ElasticIndexer failed', ['status' => $resp->status(), 'body' => $resp->body()]);
        } catch (\Throwable $e) {
            Log::error('ElasticIndexer exception: ' . $e->getMessage());
        }

        return false;
    }
}
