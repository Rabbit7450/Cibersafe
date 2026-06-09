<?php

namespace App\Console\Commands;

use App\Services\ThreatIntel\ThreatIngestionService;
use App\Services\ThreatIntel\Clients\OpenPhishClient;
use App\Services\ThreatIntel\Clients\UrlhausClient;
use Illuminate\Console\Command;

class RunThreatIngestion extends Command
{
    protected $signature = 'threat:ingest {--limit=150 : Límite por fuente}';
    protected $description = 'Ejecuta la ingesta automática de feeds OSINT';

    public function handle(ThreatIngestionService $service): int
    {
        $limit = (int) $this->option('limit');

        $this->info('Iniciando ingesta de amenazas...');

        try {
            $stats = $service->ingest([
                app(OpenPhishClient::class),
                app(UrlhausClient::class),
            ], $limit);

            $this->info(sprintf('Procesados: %d, Insertados: %d, Alertas: %d, Omitidos: %d',
                $stats['processed'], $stats['inserted'], $stats['alerts'], $stats['skipped']));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            report($e);
            $this->error('Error al ejecutar la ingesta: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
