<?php

namespace App\Console\Commands;

use App\Models\CompanyApiKey;
use App\Support\SecurityEventLogger;
use Illuminate\Console\Command;

class RevokeCompanyApiKey extends Command
{
    protected $signature = 'company:api-key:revoke {key_id : ID numérico o key_id de la API key} {--reason=manual_revoke : Razón de revocación}';

    protected $description = 'Revoca una API key de empresa.';

    public function handle(): int
    {
        $identifier = (string) $this->argument('key_id');

        $apiKey = CompanyApiKey::query()
            ->where(function ($query) use ($identifier) {
                if (ctype_digit($identifier)) {
                    $query->where('id', (int) $identifier);
                }

                $query->orWhere('key_id', $identifier);
            })
            ->first();

        if (! $apiKey) {
            $this->error('API key no encontrada.');
            return self::FAILURE;
        }

        if ($apiKey->revoked_at !== null || ! $apiKey->active) {
            $this->warn('La API key ya está revocada/inactiva.');
            return self::SUCCESS;
        }

        $apiKey->forceFill([
            'active' => false,
            'revoked_at' => now(),
        ])->save();

        try {
            app(SecurityEventLogger::class)->log(
                'company_api_key_revoked',
                'high',
                null,
                null,
                'artisan:' . $this->getName(),
                'CLI',
                [
                    'message' => sprintf('API key revocada: %s', $apiKey->key_id),
                    'company_id' => $apiKey->company_id,
                    'company_api_key_id' => $apiKey->id,
                    'key_id' => $apiKey->key_id,
                    'reason' => (string) $this->option('reason'),
                    'source' => 'artisan',
                ]
            );
        } catch (\Throwable $e) {
            $this->warn('No se pudo registrar alerta de seguridad: ' . $e->getMessage());
        }

        $this->info('API key revocada correctamente.');
        return self::SUCCESS;
    }
}
