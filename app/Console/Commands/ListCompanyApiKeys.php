<?php

namespace App\Console\Commands;

use App\Models\CompanyApiKey;
use Illuminate\Console\Command;

class ListCompanyApiKeys extends Command
{
    protected $signature = 'company:api-key:list {company_id?} {--inactive : Incluir claves inactivas/revocadas}';

    protected $description = 'Lista API keys por empresa con estado y último uso.';

    public function handle(): int
    {
        $query = CompanyApiKey::query()
            ->with('company:id,name')
            ->orderByDesc('id');

        $companyId = $this->argument('company_id');
        if ($companyId !== null) {
            $query->where('company_id', (int) $companyId);
        }

        if (! $this->option('inactive')) {
            $query->where('active', true)->whereNull('revoked_at');
        }

        $rows = $query->get();

        if ($rows->isEmpty()) {
            $this->warn('No se encontraron API keys con los filtros indicados.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Company', 'Name', 'Key ID', 'Scopes', 'Active', 'Revoked At', 'Last Used At', 'Last IP', 'Expires At'],
            $rows->map(function (CompanyApiKey $key): array {
                return [
                    $key->id,
                    $key->company?->name ?? ('#' . $key->company_id),
                    $key->name,
                    $key->key_id,
                    implode(',', (array) ($key->scopes ?? [])),
                    $key->active ? 'yes' : 'no',
                    optional($key->revoked_at)?->toDateTimeString(),
                    optional($key->last_used_at)?->toDateTimeString(),
                    $key->last_used_ip,
                    optional($key->expires_at)?->toDateTimeString(),
                ];
            })->all()
        );

        return self::SUCCESS;
    }
}
