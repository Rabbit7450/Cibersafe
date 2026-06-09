<?php

namespace App\Services\Broker;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class RedisBroker
{
    /**
     * Publish a payload to Redis (pub/sub channel). For MVP we use publish;
     * later we can switch to Streams (xadd) or Kafka.
     *
     * @param string $channel
     * @param array $payload
     * @return void
     */
    public static function publish(string $channel, array $payload): void
    {
        $message = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        try {
            // If configured to use streams, attempt XADD; otherwise use publish
            if (config('broker.use_streams', false)) {
                $stream = config('broker.redis.stream', $channel);
                // xadd: fields key value ... using raw client to support phpredis
                $client = Redis::connection(config('broker.redis.connection'))->client();
                if (method_exists($client, 'xAdd')) {
                    // phpredis method
                    $client->xAdd($stream, '*', ['data' => $message]);
                } else {
                    // fallback to rawCommand
                    $client->rawCommand('XADD', $stream, '*', 'data', $message);
                }
            } else {
                Redis::connection(config('broker.redis.connection'))->publish($channel, $message);
            }
        } catch (\Throwable $e) {
            Log::error('RedisBroker publish failed: ' . $e->getMessage());
            // Fallback: persist to local file queue to avoid message loss
            try {
                $path = storage_path('queue/pending_events.log');
                @mkdir(dirname($path), 0755, true);
                file_put_contents($path, $message . PHP_EOL, FILE_APPEND | LOCK_EX);
                Log::warning('RedisBroker fallback: event persisted to ' . $path);
            } catch (\Throwable $ex) {
                Log::error('RedisBroker fallback failed: ' . $ex->getMessage());
            }
        }
    }
}
