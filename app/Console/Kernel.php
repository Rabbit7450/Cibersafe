<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        // Ejecutar ingesta de amenazas OSINT cada hora
        $schedule->command('threat:ingest')->hourly()->withoutOverlapping();

        // Exportar reportes diariamente a las 02:00
        $schedule->command('reports:export')->dailyAt('02:00')->withoutOverlapping();
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
    }
}
