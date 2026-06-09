<?php

namespace App\Http\Middleware;

use App\Models\CompanyApiKey;
use App\Support\SecurityEventLogger;
use App\Services\GeoIp\AsnResolver;
use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCompanyApiKey
{
    public function __construct(private readonly SecurityEventLogger $securityEventLogger, private readonly AsnResolver $asnResolver)
    {
    }

    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        $rawToken = (string) ($request->header('X-Company-Api-Key') ?: '');

        // existing fallbacks for raw token remain
        if ($rawToken === '') {
            $rawToken = (string) ($request->server->get('HTTP_X_COMPANY_API_KEY') ?: $request->server->get('X-Company-Api-Key') ?: '');
        }

        if ($rawToken === '') {
            foreach ($_SERVER as $k => $v) {
                if (! is_string($k)) {
                    continue;
                }

                $upper = strtoupper(str_replace(['-', '.'], '_', $k));
                if (str_contains($upper, 'X_COMPANY_API_KEY') || str_contains($upper, 'HTTP_X_COMPANY_API_KEY')) {
                    $rawToken = (string) $v;
                    break;
                }
            }
        }

        if ($rawToken === '') {
            $auth = (string) $request->header('Authorization', '');
            if (str_starts_with($auth, 'Bearer ')) {
                $rawToken = trim(substr($auth, 7));
            }
        }

        if ($rawToken === '' || ! str_contains($rawToken, '.')) {
            return $this->deny($request, 'company_api_key_missing', 401);
        }

        [$keyId, $secret] = explode('.', $rawToken, 2);
        if ($keyId === '' || $secret === '') {
            return $this->deny($request, 'company_api_key_invalid', 401);
        }

        $apiKey = CompanyApiKey::query()
            ->where('key_id', $keyId)
            ->where('active', true)
            ->first();

        if (! $apiKey || ! Hash::check($secret, (string) $apiKey->key_hash)) {
            return $this->deny($request, 'company_api_key_unauthorized', 401, $apiKey);
        }

        if ($apiKey->revoked_at !== null) {
            return $this->deny($request, 'company_api_key_revoked', 401, $apiKey);
        }

        if ($apiKey->expires_at !== null && now()->greaterThan($apiKey->expires_at)) {
            return $this->deny($request, 'company_api_key_expired', 401, $apiKey);
        }

        if (! empty($apiKey->allowed_ips)) {
            $allowedRules = collect(explode(',', (string) $apiKey->allowed_ips))
                ->map(fn (string $rule) => trim($rule))
                ->filter()
                ->all();

            $requestIp = (string) $request->ip();
            $ipAllowed = collect($allowedRules)->contains(
                fn (string $rule) => $this->matchesIpRule($requestIp, $rule)
            );

            if (! $ipAllowed) {
                return $this->deny($request, 'company_api_key_ip_not_allowed', 403, $apiKey);
            }
        }

        if (! empty($apiKey->allowed_asns)) {
            $allowedAsns = collect(explode(',', (string) $apiKey->allowed_asns))
                ->map(fn (string $rule) => trim($rule))
                ->filter()
                ->all();

            $clientAsn = trim((string) $this->getHeaderValue($request, 'X-Client-ASN'));
            if ($clientAsn === '') {
                // Try resolving via MaxMind DB if available
                $resolved = $this->asnResolver->resolve($request->ip());
                if ($resolved !== null) {
                    $clientAsn = (string) $resolved;
                }
            }

            if ($clientAsn === '' || ! collect($allowedAsns)->contains($clientAsn)) {
                return $this->deny($request, 'company_api_key_asn_not_allowed', 403, $apiKey);
            }
        }

        if (! empty($apiKey->allowed_client_cert_fingerprints)) {
            $fingerprints = collect(explode(',', (string) $apiKey->allowed_client_cert_fingerprints))
                ->map(fn (string $rule) => strtolower(trim($rule)))
                ->filter()
                ->all();

            $verified = strtoupper(trim((string) $this->getHeaderValue($request, 'X-Client-Cert-Verified')));
            $fingerprint = strtolower(trim((string) $this->getHeaderValue($request, 'X-Client-Cert-SHA256')));

            if ($verified !== 'SUCCESS' || $fingerprint === '' || ! collect($fingerprints)->contains($fingerprint)) {
                return $this->deny($request, 'company_api_key_mtls_not_allowed', 403, $apiKey);
            }
        }

        $company = $apiKey->company;
        if (! $company || ! (bool) $company->active) {
            return $this->deny($request, 'company_inactive', 403, $apiKey);
        }

        if ($requiredScope !== null && $requiredScope !== '') {
            $scopes = is_array($apiKey->scopes) ? $apiKey->scopes : [];
            if (! in_array($requiredScope, $scopes, true)) {
                return $this->deny($request, 'company_api_key_insufficient_scope', 403, $apiKey, [
                    'required_scope' => $requiredScope,
                ]);
            }
        }

        $quotaError = $this->enforceQuota($request, $apiKey, $requiredScope);
        if ($quotaError !== null) {
            return $quotaError;
        }

        $apiKey->forceFill([
            'last_used_at' => now(),
            'last_used_ip' => $request->ip(),
        ])->save();

        $request->attributes->set('company_api_key', $apiKey);
        $request->attributes->set('company_api_secret', $secret);
        $request->attributes->set('company', $company);

        try {
            $this->securityEventLogger->log(
                'company_api_request_accepted',
                'low',
                null,
                $request->ip(),
                $request->path(),
                $request->method(),
                [
                    'company_id' => $apiKey->company_id,
                    'company_api_key_id' => $apiKey->id,
                    'key_id' => $apiKey->key_id,
                    'scope' => $requiredScope,
                ]
            );
        } catch (\Throwable) {
            // no-op
        }

        return $next($request);
    }

    private function deny(Request $request, string $error, int $status, ?CompanyApiKey $apiKey = null, array $context = []): Response
    {
        try {
            $this->securityEventLogger->log(
                'company_api_request_denied',
                $status >= 500 ? 'high' : ($status >= 400 ? 'medium' : 'low'),
                null,
                $request->ip(),
                $request->path(),
                $request->method(),
                array_merge($context, [
                    'error' => $error,
                    'company_api_key_id' => $apiKey?->id,
                    'company_id' => $apiKey?->company_id,
                ])
            );
        } catch (\Throwable) {
            // no-op
        }

        return response()->json(['error' => $error], $status);
    }

    private function enforceQuota(Request $request, CompanyApiKey $apiKey, ?string $requiredScope): ?Response
    {
        $isIngest = $requiredScope === 'company.ingest'
            || str_contains($request->path(), 'company/collectors/ingest');

        $limits = [
            'daily_per_key' => (int) config('company_api.quotas.' . ($isIngest ? 'daily_ingest_per_key' : 'daily_per_key'), 0),
            'monthly_per_key' => (int) config('company_api.quotas.' . ($isIngest ? 'monthly_ingest_per_key' : 'monthly_per_key'), 0),
            'daily_per_company' => (int) config('company_api.quotas.' . ($isIngest ? 'daily_ingest_per_company' : 'daily_per_company'), 0),
            'monthly_per_company' => (int) config('company_api.quotas.' . ($isIngest ? 'monthly_ingest_per_company' : 'monthly_per_company'), 0),
        ];

        $store = $this->resolveQuotaStore();
        $suffixDay = now()->format('Ymd');
        $suffixMonth = now()->format('Ym');

        $checks = [
            ['key' => sprintf('company_api_quota:key:%d:day:%s', $apiKey->id, $suffixDay), 'limit' => $limits['daily_per_key'], 'ttl' => now()->addDay()],
            ['key' => sprintf('company_api_quota:key:%d:month:%s', $apiKey->id, $suffixMonth), 'limit' => $limits['monthly_per_key'], 'ttl' => now()->addMonth()],
            ['key' => sprintf('company_api_quota:company:%d:day:%s', $apiKey->company_id, $suffixDay), 'limit' => $limits['daily_per_company'], 'ttl' => now()->addDay()],
            ['key' => sprintf('company_api_quota:company:%d:month:%s', $apiKey->company_id, $suffixMonth), 'limit' => $limits['monthly_per_company'], 'ttl' => now()->addMonth()],
        ];

        foreach ($checks as $check) {
            if (($check['limit'] ?? 0) <= 0) {
                continue;
            }

            $current = $this->incrementWithFallback($store, (string) $check['key'], $check['ttl']);
            if ($current > (int) $check['limit']) {
                return $this->deny($request, 'company_api_quota_exceeded', 429, $apiKey, [
                    'quota_key' => $check['key'],
                    'quota_limit' => (int) $check['limit'],
                    'quota_current' => $current,
                ]);
            }
        }

        return null;
    }

    private function resolveQuotaStore(): Repository
    {
        $preferredStore = (string) config('company_api.quotas.store', 'redis');

        try {
            return Cache::store($preferredStore);
        } catch (\Throwable) {
            return Cache::store(config('cache.default'));
        }
    }

    private function incrementWithFallback(Repository $store, string $key, $ttl): int
    {
        try {
            $store->add($key, 0, $ttl);

            return (int) $store->increment($key);
        } catch (\Throwable) {
            $fallback = Cache::store(config('cache.default'));
            $fallback->add($key, 0, $ttl);

            return (int) $fallback->increment($key);
        }
    }

    private function matchesIpRule(string $ip, string $rule): bool
    {
        if ($rule === '') {
            return false;
        }

        if (! str_contains($rule, '/')) {
            return $ip === $rule;
        }

        [$subnet, $prefix] = explode('/', $rule, 2);
        if ($subnet === '' || $prefix === '' || ! ctype_digit($prefix)) {
            return false;
        }

        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);
        if ($ipBinary === false || $subnetBinary === false) {
            return false;
        }

        if (strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $maxBits = strlen($ipBinary) * 8;
        $prefixLength = (int) $prefix;
        if ($prefixLength < 0 || $prefixLength > $maxBits) {
            return false;
        }

        if ($prefixLength === 0) {
            return true;
        }

        $fullBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
        $ipByte = ord($ipBinary[$fullBytes]);
        $subnetByte = ord($subnetBinary[$fullBytes]);

        return ($ipByte & $mask) === ($subnetByte & $mask);
    }

    private function getHeaderValue(Request $request, string $headerName): string
    {
        $val = (string) $request->header($headerName, '');
        if ($val !== '') {
            return $val;
        }

        $httpName = 'HTTP_' . strtoupper(str_replace('-', '_', $headerName));
        $val = (string) $request->server->get($httpName, $request->server->get($headerName, ''));
        if ($val !== '') {
            return $val;
        }

        foreach ($_SERVER as $k => $v) {
            if (! is_string($k)) {
                continue;
            }

            $upper = strtoupper(str_replace(['-', '.'], '_', $k));
            if (str_contains($upper, strtoupper(str_replace('-', '_', $headerName))) || str_contains($upper, $httpName)) {
                return (string) $v;
            }
        }

        return '';
    }
}
