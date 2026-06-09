<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SecurityEventLogger
{
    /**
     * @param array<string, mixed>|null $context
     */
    public function log(
        string $event,
        string $severity,
        ?int $userId,
        ?string $ip,
        ?string $route,
        ?string $method,
        ?array $context = null
    ): void {
        if (! Schema::hasTable('security_events')) {
            return;
        }

        DB::table('security_events')->insert([
            'event' => $event,
            'severity' => $severity,
            'user_id' => $userId,
            'ip' => $ip,
            'route' => $route,
            'method' => $method,
            'context' => $context === null ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }
}
