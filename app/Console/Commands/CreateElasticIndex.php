<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CreateElasticIndex extends Command
{
    protected $signature = 'elastic:create-index {index? : index name override}';
    protected $description = 'Create Elasticsearch index with recommended mappings for ciber-events';

    public function handle()
    {
        $cfg = config('storage.elastic');
        $host = rtrim($cfg['host'] ?? 'http://localhost:9200', '/');
        $index = $this->argument('index') ?: ($cfg['index'] ?? 'ciber-events');
        $url = $host . '/' . $index;

        $this->info("Creating index {$index} at {$host}");

        $body = [
            'settings' => [
                'number_of_shards' => 1,
                'number_of_replicas' => 0,
            ],
            'mappings' => [
                'properties' => [
                    '@timestamp' => ['type' => 'date'],
                    'event' => ['properties' => [
                        'kind' => ['type' => 'keyword'],
                        'category' => ['type' => 'keyword'],
                        'severity' => ['type' => 'keyword'],
                    ]],
                    'message' => ['type' => 'text'],
                    'host' => ['properties' => ['name' => ['type' => 'keyword']]],
                    'source' => ['properties' => ['ip' => ['type' => 'ip'], 'port' => ['type' => 'integer']]],
                    'geo' => ['properties' => ['latitude' => ['type' => 'float'], 'longitude' => ['type' => 'float'], 'location' => ['type' => 'geo_point']]],
                    'tags' => ['type' => 'keyword'],
                    'raw' => ['type' => 'object', 'enabled' => false],
                    'enrichment' => ['type' => 'object', 'enabled' => false],
                ],
            ],
        ];

        try {
            $resp = Http::timeout(10)->put($url, $body);
            if ($resp->successful()) {
                $this->info('Index created successfully.');
                return 0;
            }

            $this->error('Failed to create index: ' . $resp->body());
            Log::error('CreateElasticIndex failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            return 1;
        } catch (\Throwable $e) {
            $this->error('Exception: ' . $e->getMessage());
            Log::error('CreateElasticIndex exception: ' . $e->getMessage());
            return 1;
        }
    }
}
