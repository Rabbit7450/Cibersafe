<?php

namespace App\Services\Collectors;

use Illuminate\Support\Facades\Log;
use App\Services\Parser\Normalizer;
use App\Services\Broker\RedisBroker;

class CollectorManager
{
    /**
     * Handle an incoming event payload from a collector.
     * Normalize and publish to broker for downstream processing.
     *
     * @param array $payload
     * @param array $meta
     * @return void
     */
    public static function handle(array $payload, array $meta = []) : void
    {
        $normalized = Normalizer::normalize($payload, $meta);

        // Publish to broker (Redis Streams preferred)
        $useStreams = config('broker.redis.use_streams', true) || config('broker.use_streams', true);
        if ($useStreams) {
            $channel = config('broker.redis.stream', config('broker.redis.channel', 'ciber:events:stream'));
            RedisBroker::publish($channel, $normalized);
        } else {
            $channel = config('broker.redis.channel', 'ciber:events');
            RedisBroker::publish($channel, $normalized);
        }

        // Also log at debug level for local troubleshooting
        Log::debug('CollectorManager published normalized event', ['channel' => $channel, 'event' => $normalized]);
    }
}
