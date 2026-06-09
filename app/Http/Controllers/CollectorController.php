<?php

namespace App\Http\Controllers;

use App\Models\Collector;
use App\Support\SecurityEventLogger;
use App\Support\SecurityAlertService;
use App\Enums\UserRole;
use App\Support\CompanyApiPayloadCanonicalizer;
use App\Services\Collectors\CollectorManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class CollectorController extends Controller
{
    public function __construct(private readonly SecurityEventLogger $securityEventLogger, private readonly SecurityAlertService $securityAlertService)
    {
    }

    public function ingest(Request $request)
    {
        $collector = $this->resolveCollectorFromHeaders($request);

        if (! $collector && ! $this->authenticateSharedSecret($request)) {
            Log::warning('Collector ingest authentication failed', ['ip' => $request->ip()]);
            return response()->json(['error' => 'unauthorized'], 401);
        }

        return $this->dispatchCollectorPayload($request, $collector);
    }

    public function ingestForCompany(Request $request)
    {
        $company = $request->attributes->get('company');
        if (! $company) {
            return response()->json(['error' => 'company_context_missing'], 401);
        }

        $collector = $this->resolveCollectorFromHeaders($request);
        if (! $collector) {
            return response()->json(['error' => 'collector_token_required'], 401);
        }

        if ((int) $collector->company_id !== (int) $company->id) {
            Log::warning('Collector/company mismatch on company ingest', [
                'collector_id' => $collector->id,
                'collector_company_id' => $collector->company_id,
                'auth_company_id' => $company->id,
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'collector_company_mismatch'], 403);
        }

        $replay = $this->validateReplayProtection($request);
        if ($replay !== null) {
            return $replay;
        }

        return $this->dispatchCollectorPayload($request, $collector);
    }

    private function dispatchCollectorPayload(Request $request, ?Collector $collector)
    {
        $validationError = $this->validateIngestPayload($request);
        if ($validationError !== null) {
            return $validationError;
        }

        $payload = $request->all();

        $meta = [
            'ip' => $request->ip(),
            'headers' => $this->sanitizeHeaders($request->headers->all()),
        ];

        if ($collector) {
            $meta['collector_id'] = $collector->id;
            $meta['company_id'] = $collector->company_id ?? null;
        }

        try {
            CollectorManager::handle($payload, $meta);

            // Notify analysts/admins about received event (low severity)
            try {
                $companyId = $meta['company_id'] ?? ($collector?->company_id ?? null);
                $title = 'Nuevo evento recibido';
                $msg = 'Se ha recibido un nuevo evento' . ($companyId ? " para la empresa {$companyId}" : '');
                $url = $companyId ? "/companies/{$companyId}/events" : '/company/events';

                $this->securityAlertService->notify(
                    request(),
                    'company_event_received',
                    'low',
                    $title,
                    $msg,
                    $url,
                    [UserRole::Analyst->value, UserRole::Admin->value],
                    null,
                    [
                        'collector_id' => $collector?->id ?? null,
                        'sample' => is_array($payload) ? array_slice($payload, 0, 3) : null,
                    ]
                );
            } catch (\Throwable $notifyEx) {
                Log::warning('Failed to notify analysts: ' . $notifyEx->getMessage());
            }

        } catch (\Throwable $e) {
            Log::error('Collector ingest error: ' . $e->getMessage());
            return response()->json(['error' => 'ingest_error'], 500);
        }

        return response()->json(['status' => 'ok']);
    }

    private function validateReplayProtection(Request $request)
    {
        $timestamp = (string) $request->header('X-Request-Timestamp', '');
        $nonce = (string) $request->header('X-Request-Nonce', '');
        $signature = (string) $request->header('X-Request-Signature', '');

        // Tests sometimes pass headers via the server array without the HTTP_ prefix.
        if ($timestamp === '') {
            $timestamp = (string) $request->server('HTTP_X_REQUEST_TIMESTAMP', $request->server('X-Request-Timestamp', ''));
        }
        if ($nonce === '') {
            $nonce = (string) $request->server('HTTP_X_REQUEST_NONCE', $request->server('X-Request-Nonce', ''));
        }
        if ($signature === '') {
            $signature = (string) $request->server('HTTP_X_REQUEST_SIGNATURE', $request->server('X-Request-Signature', ''));
        }

        if ($timestamp === '' || $nonce === '') {
            return $this->rejectCompanyRequest($request, 'request_protection_headers_required', 422);
        }

        if (! ctype_digit($timestamp)) {
            return $this->rejectCompanyRequest($request, 'request_timestamp_invalid', 422);
        }

        if (strlen($nonce) < 16 || strlen($nonce) > 128) {
            return $this->rejectCompanyRequest($request, 'request_nonce_invalid', 422);
        }

        $hmacRequired = (bool) config('company_api.ingest.require_hmac_signature', true);
        if ($hmacRequired) {
            if ($signature === '') {
                return $this->rejectCompanyRequest($request, 'request_signature_required', 422);
            }

            if (! preg_match('/^sha256=[a-f0-9]{64}$/i', $signature)) {
                return $this->rejectCompanyRequest($request, 'request_signature_invalid', 422);
            }

            $companySecret = (string) $request->attributes->get('company_api_secret', '');
            if ($companySecret === '') {
                return $this->rejectCompanyRequest($request, 'company_api_secret_missing', 401);
            }

            $payload = $this->normalizePayloadForSignature($request);
            $canonicalBody = CompanyApiPayloadCanonicalizer::canonicalize($payload);
            $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $nonce . '.' . $canonicalBody, $companySecret);

            if (app()->environment('testing')) {
                try {
                    Log::debug('TESTING - company ingest signature debug', [
                        'raw_body' => (string) $request->getContent(),
                        'payload_decoded' => $payload,
                        'canonical' => $canonicalBody,
                        'expected' => $expected,
                        'received_signature' => $signature,
                        'timestamp' => $timestamp,
                        'nonce' => $nonce,
                    ]);
                } catch (\Throwable $ex) {
                    Log::debug('Failed to write testing signature debug: ' . $ex->getMessage());
                }
            }

            if (! hash_equals($expected, strtolower($signature))) {
                Log::info('company ingest signature mismatch', [
                    'expected' => $expected,
                    'signature' => $signature,
                    'canonical' => $canonicalBody,
                    'timestamp' => $timestamp,
                    'nonce' => $nonce,
                ]);

                return $this->rejectCompanyRequest($request, 'request_signature_mismatch', 422);
            }
        }

        $tolerance = max(30, (int) config('company_api.ingest.timestamp_tolerance_seconds', 300));
        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return $this->rejectCompanyRequest($request, 'request_timestamp_expired', 422);
        }

        $apiKey = $request->attributes->get('company_api_key');
        $keyId = $apiKey?->key_id ?? 'unknown';
        $nonceCacheKey = sprintf('company_api_nonce:%s:%s', $keyId, $nonce);
        $ttl = max(60, (int) config('company_api.ingest.nonce_ttl_seconds', 600));

        if (! $this->storeNonce($nonceCacheKey, $ttl)) {
            return $this->rejectCompanyRequest($request, 'request_nonce_replayed', 422);
        }

        return null;
    }

    private function validateIngestPayload(Request $request)
    {
        $contentType = (string) $request->header('Content-Type', '');
        if (! str_contains(strtolower($contentType), 'application/json')) {
            return response()->json(['error' => 'content_type_invalid'], 415);
        }

        $maxPayloadBytes = max(4096, (int) config('company_api.ingest.max_payload_bytes', 65536));
        $rawBody = (string) $request->getContent();
        if (strlen($rawBody) > $maxPayloadBytes) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }

        if (! is_array($request->all()) || $request->all() === []) {
            return response()->json(['error' => 'payload_invalid'], 422);
        }

        $requiredKeys = (array) config('company_api.ingest.required_payload_keys', ['source', 'raw', 'meta']);
        foreach ($requiredKeys as $requiredKey) {
            if (! $request->has($requiredKey) || ! is_array($request->input($requiredKey))) {
                return response()->json(['error' => 'payload_missing_key', 'key' => $requiredKey], 422);
            }
        }

        return null;
    }

    private function normalizePayloadForSignature(Request $request): array
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            $raw = (string) $request->getContent();
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && $decoded !== []) {
                return $decoded;
            }
        }

        return is_array($payload) ? $payload : [];
    }

    private function sanitizeHeaders(array $headers): array
    {
        $sensitive = [
            'authorization',
            'x-company-api-key',
            'x-collector-token',
            'x-collector-secret',
            'cookie',
            'set-cookie',
        ];

        foreach ($sensitive as $key) {
            if (array_key_exists($key, $headers)) {
                $headers[$key] = ['[REDACTED]'];
            }
        }

        return $headers;
    }

    private function resolveCollectorFromHeaders(Request $request): ?Collector
    {
        $token = (string) $request->header('X-Collector-Token', '');

        if ($token === '') {
            $token = (string) ($request->server->get('HTTP_X_COLLECTOR_TOKEN') ?: $request->server->get('X-Collector-Token') ?: '');
        }

        if ($token === '') {
            foreach ($_SERVER as $k => $v) {
                if (! is_string($k)) {
                    continue;
                }

                $upper = strtoupper(str_replace(['-', '.'], '_', $k));
                if (str_contains($upper, 'X_COLLECTOR_TOKEN') || str_contains($upper, 'HTTP_X_COLLECTOR_TOKEN')) {
                    $token = (string) $v;
                    break;
                }
            }
        }
        if ($token === '') {
            return null;
        }

        $collectors = Collector::query()->where('active', true)->get();

        foreach ($collectors as $collectorModel) {
            if (! $collectorModel instanceof Collector) {
                continue;
            }

            if (! Hash::check($token, (string) $collectorModel->token)) {
                continue;
            }

            if (! empty($collectorModel->allowed_ips)) {
                $allowed = array_map('trim', explode(',', (string) $collectorModel->allowed_ips));
                if (! in_array($request->ip(), $allowed, true)) {
                    Log::warning('Collector ingest IP not allowed', [
                        'collector' => $collectorModel->id,
                        'ip' => $request->ip(),
                    ]);

                    return null;
                }

            }

            try {
                DB::table('collectors')->where('id', $collectorModel->id)->update([
                    'last_seen_at' => now()->format('Y-m-d H:i:s'),
                    'last_ip' => $request->ip(),
                ]);
            } catch (\Throwable $e) {
                Log::debug('Failed to update collector last_seen: ' . $e->getMessage());
            }

            return $collectorModel;
        }

        return null;
    }

    private function authenticateSharedSecret(Request $request): bool
    {
        $secret = (string) $request->header('X-Collector-Secret', '');
        $configured = (string) config('collectors.shared_secret', '');

        if ($configured === '') {
            Log::warning('Collector ingest attempted but no shared secret configured.');
            return false;
        }

        return hash_equals($configured, $secret);
    }

    private function rejectCompanyRequest(Request $request, string $error, int $status)
    {
        try {
            $apiKey = $request->attributes->get('company_api_key');

            $this->securityEventLogger->log(
                'company_api_ingest_rejected',
                $status >= 500 ? 'high' : 'medium',
                null,
                $request->ip(),
                $request->path(),
                $request->method(),
                [
                    'error' => $error,
                    'company_id' => $apiKey?->company_id,
                    'company_api_key_id' => $apiKey?->id,
                ]
            );
        } catch (\Throwable) {
            // no-op
        }

        $body = ['error' => $error];
        if (app()->environment('testing')) {
            $body['debug'] = [
                'headers' => $request->headers->all(),
                'server_sample' => array_slice($_SERVER, 0, 40),
                'raw_body' => (string) $request->getContent(),
                'payload' => $request->json()->all(),
            ];

            try {
                $dump = json_encode([
                    'at' => now()->toDateTimeString(),
                    'error' => $error,
                    'debug' => $body['debug'],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                file_put_contents(storage_path('logs/company_debug.log'), $dump . PHP_EOL . str_repeat('-',80) . PHP_EOL, FILE_APPEND | LOCK_EX);
            } catch (\Throwable $ex) {
                Log::debug('Failed to write company_debug.log: ' . $ex->getMessage());
            }
        }

        return response()->json($body, $status);
    }

    private function storeNonce(string $nonceCacheKey, int $ttl): bool
    {
        $stores = [
            (string) config('company_api.ingest.nonce_store', 'redis'),
            (string) config('cache.default', 'array'),
            'array',
        ];

        foreach ($stores as $storeName) {
            try {
                $cacheStore = Cache::store($storeName);

                return $cacheStore->add($nonceCacheKey, 1, now()->addSeconds($ttl));
            } catch (\Throwable) {
                continue;
            }
        }

        return true;
    }
}
