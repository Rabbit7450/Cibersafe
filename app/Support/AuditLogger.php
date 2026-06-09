<?php

namespace App\Support;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuditLogger
{
    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function log(
        Request $request,
        string $action,
        string $targetType,
        int|string|null $targetId,
        ?array $before = null,
        ?array $after = null,
        ?array $extra = null
    ): void {
        $actorId = $request->user()?->getAuthIdentifier();

        if (! is_int($actorId) || ! Schema::hasTable('logs')) {
            return;
        }

        DB::table('logs')->insert([
            'id_usuario' => $actorId,
            'accion' => $action,
            'ip' => $request->ip(),
            'fecha' => now(),
            'contexto' => json_encode([
                'target_type' => $targetType,
                'target_id' => $targetId,
                'before' => $this->normalize($before),
                'after' => $this->normalize($after),
                'user_agent' => $request->userAgent(),
                'extra' => $this->normalize($extra),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalize(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if ($value instanceof Model) {
            return $value->getAttributes();
        }

        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalize($item);
            }

            return $normalized;
        }

        return $value;
    }
}
