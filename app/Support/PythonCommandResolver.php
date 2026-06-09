<?php

namespace App\Support;

use Symfony\Component\Process\Process;

class PythonCommandResolver
{
    /**
     * @return array<int, string>
     */
    public static function resolveThreatIntelCommand(): array
    {
        $configured = trim((string) config('services.threatintel.ml_python_bin', 'python'));
        $candidates = [];

        if ($configured !== '') {
            $candidates[] = [$configured];
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = ['py', '-3'];
            $candidates[] = ['python'];
        } else {
            $candidates[] = ['python3'];
            $candidates[] = ['python'];
        }

        $seen = [];
        foreach ($candidates as $candidate) {
            $key = implode("\0", $candidate);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            if (self::isAvailable($candidate)) {
                return $candidate;
            }
        }

        return $configured !== '' ? [$configured] : (PHP_OS_FAMILY === 'Windows' ? ['py', '-3'] : ['python3']);
    }

    /**
     * @param array<int, string> $baseCommand
     */
    private static function isAvailable(array $baseCommand): bool
    {
        $probe = new Process([...$baseCommand, '--version']);
        $probe->setTimeout(5);

        try {
            $probe->run();
            return $probe->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }
}
