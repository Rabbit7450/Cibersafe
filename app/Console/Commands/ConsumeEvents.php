<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\Services\Enrichment\GeoIpService;
use App\Services\Enrichment\ThreatIntelService;

class ConsumeEvents extends Command
{
    protected $signature = 'events:consume {--channel= : Redis channel to subscribe}';
    protected $description = 'Subscribe to Redis channel and process incoming events (enrich + store)';

    public function handle()
    {
        $channel = $this->option('channel') ?: config('broker.redis.channel', 'ciber:events');

        $this->info("Consuming events from Redis channel: {$channel}");

        // First, drain any locally persisted fallback events
        $drained = \App\Services\Queue\FileQueue::drain(function ($data) {
            // process same as a consumed message
            $this->processMessage($data);
        });
        $this->info("Drained {$drained} pending events from local queue");

        // If configured to use streams, use XREADGROUP to consume reliably
        if (config('broker.redis.use_streams', true)) {
            $stream = config('broker.redis.stream');
            $group = config('broker.redis.group', 'ciber_group');
            $consumer = 'consumer_' . getmypid();

            $client = Redis::connection(config('broker.redis.connection'))->client();
            try {
                if (method_exists($client, 'xGroup')) {
                    $client->xGroup('CREATE', $stream, $group, '\$');
                } else {
                    $client->rawCommand('XGROUP', 'CREATE', $stream, $group, '\$', 'MKSTREAM');
                }
            } catch (\Throwable $e) {
                // group may already exist
            }

            while (true) {
                try {
                    if (method_exists($client, 'xReadGroup')) {
                        $resp = $client->xReadGroup($group, $consumer, [$stream => '>'], 10, 2000);
                    } else {
                        $resp = $client->rawCommand('XREADGROUP', 'GROUP', $group, $consumer, 'COUNT', '10', 'BLOCK', '2000', 'STREAMS', $stream, '>');
                    }

                    if ($resp) {
                        foreach ($resp as $streamName => $messages) {
                            foreach ($messages as $id => $fields) {
                                $msg = is_array($fields) && isset($fields['data']) ? $fields['data'] : (is_array($fields) ? reset($fields) : $fields);
                                $data = json_decode($msg, true);
                                if (is_array($data)) {
                                    $this->processMessage($data);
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
                    Log::error('ConsumeEvents stream loop error: ' . $e->getMessage());
                    sleep(1);
                }
            }
        }

        // fallback to pub/sub if streams disabled
        Redis::connection(config('broker.redis.connection'))->subscribe([$channel], function ($message, $channelName) {
            try {
                $data = json_decode($message, true);
                if (!is_array($data)) {
                    Log::warning('ConsumeEvents: invalid message payload');
                    return;
                }
                $this->processMessage($data);
            } catch (\Throwable $e) {
                Log::error('ConsumeEvents error: ' . $e->getMessage());
            }
        });

        return 0;
    }

    private function processMessage(array $data): void
    {
        try {
            $src = $data['source']['ip'] ?? ($data['meta']['ip'] ?? null);
            $geo = $src ? GeoIpService::lookup($src) : [];

            $tiIp = $src ? ThreatIntelService::check($src) : ['matched' => false, 'source' => null];
            $domain = $data['raw']['domain'] ?? $data['raw']['host'] ?? null;
            $tiDomain = $domain ? ThreatIntelService::check((string) $domain) : ['matched' => false, 'source' => null];

            $enriched = array_merge($data, [
                'enrichment' => [
                    'geo' => $geo,
                    'threat_ip' => $tiIp,
                    'threat_domain' => $tiDomain,
                ],
            ]);

            $line = json_encode($enriched, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
            file_put_contents(storage_path('logs/enriched_events.log'), $line, FILE_APPEND | LOCK_EX);
            Log::info('ConsumeEvents: enriched event stored');
        } catch (\Throwable $e) {
            Log::error('ConsumeEvents processMessage error: ' . $e->getMessage());
            throw $e;
        }
    }
}
