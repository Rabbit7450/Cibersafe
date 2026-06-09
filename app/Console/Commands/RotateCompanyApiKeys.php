<?php

namespace App\Console\Commands;

use App\Models\CompanyApiKey;
use App\Support\SecurityEventLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RotateCompanyApiKeys extends Command
{
    protected $signature = 'company:api-key:rotate-stale
                            {--max-age-days=90 : Máximo de días de antigüedad para una key activa}
                            {--company-id= : Filtrar por empresa}
                            {--create-replacement : Crear reemplazo al revocar}
                            {--dry-run : Solo mostrar qué se haría}';

    protected $description = 'Rota automáticamente API keys antiguas por política de antigüedad.';

    public function handle(): int
    {
        $maxAgeDays = max(1, (int) $this->option('max-age-days'));
        $cutoff = now()->subDays($maxAgeDays);
        $companyId = $this->option('company-id');
        $dryRun = (bool) $this->option('dry-run');
        $createReplacement = (bool) $this->option('create-replacement');

        $query = CompanyApiKey::query()
            ->where('active', true)
            ->whereNull('revoked_at')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id');

        if ($companyId !== null && $companyId !== '') {
            $query->where('company_id', (int) $companyId);
        }

        $keys = $query->get();

        if ($keys->isEmpty()) {
            $this->info('No hay API keys que requieran rotación por antigüedad.');
            return self::SUCCESS;
        }

        $this->warn(sprintf('Se evaluaron %d keys para rotación (max-age-days=%d).', $keys->count(), $maxAgeDays));

        $replacements = [];

        foreach ($keys as $apiKey) {
            if ($dryRun) {
                $this->line(sprintf('[DRY-RUN] revocar key id=%d key_id=%s company_id=%d', $apiKey->id, $apiKey->key_id, $apiKey->company_id));
                continue;
            }

            $apiKey->forceFill([
                'active' => false,
                'revoked_at' => now(),
            ])->save();

            if ($createReplacement) {
                $newKeyId = 'cmp_' . Str::lower(Str::random(20));
                $newSecret = Str::random(48);

                $replacement = CompanyApiKey::create([
                    'company_id' => $apiKey->company_id,
                    'name' => $apiKey->name . '-rotated-' . now()->format('YmdHis'),
                    'key_id' => $newKeyId,
                    'key_hash' => Hash::make($newSecret),
                    'scopes' => is_array($apiKey->scopes) ? $apiKey->scopes : [],
                    'allowed_ips' => $apiKey->allowed_ips,
                    'active' => true,
                    'expires_at' => $apiKey->expires_at,
                    'created_by' => $apiKey->created_by,
                ]);

                $replacements[] = [
                    'old_key_id' => $apiKey->key_id,
                    'new_key_id' => $replacement->key_id,
                    'plain' => $replacement->key_id . '.' . $newSecret,
                ];
            }

            try {
                app(SecurityEventLogger::class)->log(
                    'company_api_key_rotated',
                    'high',
                    null,
                    null,
                    'artisan:' . $this->getName(),
                    'CLI',
                    [
                        'company_id' => $apiKey->company_id,
                        'company_api_key_id' => $apiKey->id,
                        'key_id' => $apiKey->key_id,
                        'reason' => 'automatic_rotation_by_age',
                        'max_age_days' => $maxAgeDays,
                    ]
                );
            } catch (\Throwable $e) {
                $this->warn('No se pudo registrar evento de seguridad: ' . $e->getMessage());
            }

            $this->info(sprintf('Revocada key id=%d key_id=%s company_id=%d', $apiKey->id, $apiKey->key_id, $apiKey->company_id));
        }

        if ($dryRun) {
            $this->comment('Ejecución en modo dry-run; no se aplicaron cambios.');
            return self::SUCCESS;
        }

        if (! empty($replacements)) {
            $this->newLine();
            $this->warn('Se generaron claves de reemplazo (guárdalas ahora):');
            foreach ($replacements as $row) {
                $this->line(sprintf('old=%s new=%s token=%s', $row['old_key_id'], $row['new_key_id'], $row['plain']));
            }
        }

        return self::SUCCESS;
    }
}
