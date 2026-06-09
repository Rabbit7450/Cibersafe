<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyApiKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateCompanyApiKey extends Command
{
    protected $signature = 'company:api-key:create
                            {company_id : ID de la empresa}
                            {name=default : Nombre descriptivo de la key}
                            {--expires-days=365 : Días de validez}
                            {--scopes=company.read,company.ingest : Scopes separados por coma}
                            {--allowed-ips= : Lista de IPs permitidas separadas por coma}
                            {--allowed-asns= : Lista de ASN permitidos separadas por coma}
                            {--allowed-client-cert-fingerprints= : Lista de fingerprints SHA256 permitidos separadas por coma}';

    protected $description = 'Crea una API key para una empresa (se muestra una sola vez)';

    public function handle(): int
    {
        $companyId = (int) $this->argument('company_id');
        $name = (string) $this->argument('name');
        $expiresDays = max(1, (int) $this->option('expires-days'));
        $scopes = collect(explode(',', (string) $this->option('scopes')))
            ->map(fn (string $s) => trim($s))
            ->filter()
            ->values()
            ->all();
        $allowedIps = trim((string) $this->option('allowed-ips'));
        $allowedAsns = trim((string) $this->option('allowed-asns'));
        $allowedClientCertFingerprints = trim((string) $this->option('allowed-client-cert-fingerprints'));

        $company = Company::find($companyId);
        if (! $company) {
            $this->error('Empresa no encontrada.');
            return self::FAILURE;
        }

        $keyId = 'cmp_' . Str::lower(Str::random(20));
        $secret = Str::random(48);
        $plainKey = $keyId . '.' . $secret;

        CompanyApiKey::create([
            'company_id' => $company->id,
            'name' => $name,
            'key_id' => $keyId,
            'key_hash' => Hash::make($secret),
            'scopes' => $scopes,
            'allowed_ips' => $allowedIps !== '' ? $allowedIps : null,
            'allowed_asns' => $allowedAsns !== '' ? $allowedAsns : null,
            'allowed_client_cert_fingerprints' => $allowedClientCertFingerprints !== '' ? $allowedClientCertFingerprints : null,
            'active' => true,
            'expires_at' => now()->addDays($expiresDays),
            'created_by' => null,
        ]);

        $this->newLine();
        $this->info('API key creada correctamente.');
        $this->line('Empresa: ' . $company->name . ' (#' . $company->id . ')');
        $this->line('Nombre: ' . $name);
        $this->line('Scopes: ' . implode(', ', $scopes));
        if ($allowedIps !== '') {
            $this->line('IPs permitidas: ' . $allowedIps);
        }
        if ($allowedAsns !== '') {
            $this->line('ASNs permitidos: ' . $allowedAsns);
        }
        if ($allowedClientCertFingerprints !== '') {
            $this->line('Fingerprints mTLS permitidos: ' . $allowedClientCertFingerprints);
        }
        $this->line('Expira: ' . now()->addDays($expiresDays)->toDateTimeString());
        $this->newLine();
        $this->warn('Guarda esta key ahora:');
        $this->line($plainKey);
        $this->newLine();

        return self::SUCCESS;
    }
}
