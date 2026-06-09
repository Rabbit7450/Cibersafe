<?php

namespace App\Services\Queue;

class FileQueue
{
    public static function enqueue(array $payload): bool
    {
        $path = storage_path('queue/pending_events.log');
        try {
            @mkdir(dirname($path), 0755, true);
            $line = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
            file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
            return true;
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
    }

    /**
     * Drain stored events calling $handler(array $event):void for each.
     * Successful processing removes the line.
     *
     * @param callable $handler
     * @return int processed count
     */
    public static function drain(callable $handler): int
    {
        $path = storage_path('queue/pending_events.log');
        if (!file_exists($path)) {
            return 0;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (empty($lines)) {
            return 0;
        }

        $remaining = [];
        $processed = 0;
        foreach ($lines as $line) {
            try {
                $data = json_decode($line, true);
                if (!is_array($data)) {
                    $remaining[] = $line;
                    continue;
                }
                $handler($data);
                $processed++;
            } catch (\Throwable $e) {
                // keep the line for later retry
                $remaining[] = $line;
            }
        }

        // overwrite file with remaining lines
        file_put_contents($path, implode(PHP_EOL, $remaining) . (empty($remaining) ? '' : PHP_EOL), LOCK_EX);
        return $processed;
    }
}
