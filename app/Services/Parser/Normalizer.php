<?php

namespace App\Services\Parser;

class Normalizer
{
    /**
     * Normalize incoming collector payload into a common schema (simple ECS-like).
     *
     * @param array $payload
     * @param array $meta
     * @return array
     */
    public static function normalize(array $payload, array $meta = []): array
    {
        $now = now()->toIso8601String();

        $normalized = [
            '@timestamp' => $payload['timestamp'] ?? $now,
            'event' => [
                'created' => $payload['timestamp'] ?? $now,
                'kind' => $payload['kind'] ?? 'alert',
                'category' => $payload['category'] ?? ($payload['type'] ?? 'unknown'),
                'severity' => $payload['severity'] ?? ($payload['level'] ?? 'info'),
            ],
            'message' => $payload['message'] ?? $payload['msg'] ?? '',
            'log' => [
                'original' => $payload,
            ],
            'host' => [
                'name' => $payload['host'] ?? $meta['ip'] ?? ($payload['hostname'] ?? null),
            ],
            'source' => [
                'ip' => $payload['src_ip'] ?? $payload['source_ip'] ?? $meta['ip'] ?? null,
                'port' => $payload['src_port'] ?? null,
            ],
            'tags' => $payload['tags'] ?? [],
            'raw' => $payload,
            'meta' => $meta,
        ];

        return $normalized;
    }
}
