<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\Services\Storage\ElasticIndexer;

class IndexEvents extends Command
{
    protected $signature = 'events:index {--channel= : Redis channel to subscribe} {--index= : Elasticsearch index override}';
    protected $description = 'Subscribe to Redis channel and index incoming events into Elasticsearch';

    public function handle()
    {
        $channel = $this->option('channel') ?: config('broker.redis.channel', 'ciber:events');
        $this->info("Indexing events from Redis channel: {$channel}");

        // First, drain local fallback queue
        $drained = \App\Services\Queue\FileQueue::drain(function ($data) {
            $this->indexMessage($data);
        });
        $this->info("Drained {$drained} pending events from local queue");

        // If using streams, create consumer group and use XREADGROUP loop
        if (config('broker.redis.use_streams', true)) {
            $stream = config('broker.redis.stream');
            $group = config('broker.redis.group', 'ciber_group');
            $consumer = 'indexer_' . getmypid();

            $client = Redis::connection(config('broker.redis.connection'))->client();
            try {
                if (method_exists($client, 'xGroup')) {
                    // phpredis: xGroup
                    $client->xGroup('CREATE', $stream, $group, '\$');
                } else {
                    // try raw command (may fail if group exists)
                    $client->rawCommand('XGROUP', 'CREATE', $stream, $group, '\$', 'MKSTREAM');
                }
            } catch (\Throwable $e) {
                // ignore if group exists
            }

            // loop reading messages
            while (true) {
                try {
                    $resp = null;
                    if (method_exists($client, 'xReadGroup')) {
                        $resp = $client->xReadGroup($group, $consumer, [$stream => '>'], 10, 2000);
                    } else {
                        $resp = $client->rawCommand('XREADGROUP', 'GROUP', $group, $consumer, 'COUNT', '10', 'BLOCK', '2000', 'STREAMS', $stream, '>');
                    }
                    if ($resp) {
                        // resp structure: [stream => [id => [ 'data' => message ]]]
                        foreach ($resp as $streamName => $messages) {
                            foreach ($messages as $id => $fields) {
                                $msg = is_array($fields) && isset($fields['data']) ? $fields['data'] : (is_array($fields) ? reset($fields) : $fields);
                                $data = json_decode($msg, true);
                                if (is_array($data)) {
                                    $this->indexMessage($data);
                                    // ack
                                    if (method_exists($client, 'xAck')) {
                                        $client->xAck($stream, $group, [$id]);
                                    } else {
                                        $client->rawCommand('XACK', $stream, $group, $id);
                                    }
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::error('IndexEvents stream loop error: ' . $e->getMessage());
                    sleep(1);
                }
            }
        }

        return 0;
    }

    private function indexMessage(array $data): void
    {
        $indexName = $this->option('index') ?: config('storage.elastic.index');
        $ok = ElasticIndexer::index($data, $indexName);
        if (! $ok) {
            $line = json_encode(['failed_at' => now()->toIso8601String(), 'payload' => $data]) . PHP_EOL;
            file_put_contents(storage_path('logs/index_failures.log'), $line, FILE_APPEND | LOCK_EX);
            Log::error('IndexEvents: failed to index event, written to DLQ');
        } else {
            Log::info('IndexEvents: event indexed', ['index' => $indexName]);
        }
    }

}
