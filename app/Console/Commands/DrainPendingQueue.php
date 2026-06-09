<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class DrainPendingQueue extends Command
{
    protected $signature = 'queue:drain-pending {--to-redis : push back to Redis channel instead of indexing}';
    protected $description = 'Drain local fallback queue and re-publish to Redis (or index directly)';

    public function handle()
    {
        $toRedis = $this->option('to-redis');
        $count = \App\Services\Queue\FileQueue::drain(function ($data) use ($toRedis) {
            if ($toRedis) {
                // try to publish again
                try {
                    \App\Services\Broker\RedisBroker::publish(config('broker.redis.channel'), $data);
                } catch (\Throwable $e) {
                    Log::error('DrainPendingQueue publish failed: ' . $e->getMessage());
                    // rethrow to keep item in file
                    throw $e;
                }
            } else {
                // index directly
                \App\Services\Storage\ElasticIndexer::index($data, config('storage.elastic.index'));
            }
        });

        $this->info("Drained {$count} pending events");
        return 0;
    }
}
