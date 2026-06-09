<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Support\SecurityEventLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CompanyApiKeyAdminController extends Controller
{
    public function __construct(private readonly SecurityEventLogger $securityEventLogger)
    {
    }

    public function index(Request $request)
    {
        $keys = CompanyApiKey::query()
            ->with('company:id,name')
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', (int) $request->input('company_id')))
            ->when($request->filled('status'), function ($q) use ($request) {
                $status = (string) $request->input('status');

                if ($status === 'active') {
                    $q->where('active', true)->whereNull('revoked_at');
                }

                if ($status === 'revoked') {
                    $q->where(function ($inner) {
                        $inner->where('active', false)->orWhereNotNull('revoked_at');
                    });
                }

                if ($status === 'expired') {
                    $q->whereNotNull('expires_at')->where('expires_at', '<', now());
                }
            })
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->input('q'));
                $q->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', '%' . $term . '%')
                        ->orWhere('key_id', 'like', '%' . $term . '%');
                });
            })
            ->orderByDesc('id')
            ->paginate(20)
            ->appends($request->except('page'));

        $companies = Company::query()->orderBy('name')->get(['id', 'name']);

        $metrics = [
            'active_keys' => CompanyApiKey::query()->where('active', true)->whereNull('revoked_at')->count(),
            'revoked_keys' => CompanyApiKey::query()->where(function ($q) {
                $q->where('active', false)->orWhereNotNull('revoked_at');
            })->count(),
            'used_last_24h' => CompanyApiKey::query()->where('last_used_at', '>=', now()->subDay())->count(),
            'expired_keys' => CompanyApiKey::query()->whereNotNull('expires_at')->where('expires_at', '<', now())->count(),
            'denied_24h' => 0,
            'ingest_rejected_24h' => 0,
            'quota_exceeded_24h' => 0,
            'accepted_24h' => 0,
        ];

        $recentEvents = collect();
        $topKeys = collect();
        $topCompanies = collect();
        $recentAccesses = collect();

        if (Schema::hasTable('security_events')) {
            $eventsQuery = DB::table('security_events')->where('created_at', '>=', now()->subDay());

            $metrics['denied_24h'] = (clone $eventsQuery)
                ->where('event', 'company_api_request_denied')
                ->count();

            $metrics['ingest_rejected_24h'] = (clone $eventsQuery)
                ->where('event', 'company_api_ingest_rejected')
                ->count();

            $metrics['quota_exceeded_24h'] = (clone $eventsQuery)
                ->where('event', 'company_api_request_denied')
                ->where('context', 'like', '%company_api_quota_exceeded%')
                ->count();

            $acceptedEvents = (clone $eventsQuery)
                ->where('event', 'company_api_request_accepted')
                ->orderByDesc('created_at')
                ->limit(1000)
                ->get();

            $metrics['accepted_24h'] = $acceptedEvents->count();

            $keyCounts = [];
            $companyCounts = [];

            foreach ($acceptedEvents as $event) {
                $context = json_decode((string) ($event->context ?? '{}'), true);
                $keyId = (int) ($context['company_api_key_id'] ?? 0);
                $companyId = (int) ($context['company_id'] ?? 0);

                if ($keyId > 0) {
                    $keyCounts[$keyId] = ($keyCounts[$keyId] ?? 0) + 1;
                }

                if ($companyId > 0) {
                    $companyCounts[$companyId] = ($companyCounts[$companyId] ?? 0) + 1;
                }
            }

            if (! empty($keyCounts)) {
                $keysById = CompanyApiKey::query()
                    ->with('company:id,name')
                    ->whereIn('id', array_keys($keyCounts))
                    ->get()
                    ->keyBy('id');

                $topKeys = collect($keyCounts)
                    ->sortDesc()
                    ->take(10)
                    ->map(function (int $count, int $keyId) use ($keysById) {
                        $apiKey = $keysById->get($keyId);

                        return [
                            'id' => $keyId,
                            'name' => $apiKey?->name ?? 'Key #' . $keyId,
                            'key_id' => $apiKey?->key_id ?? null,
                            'company' => $apiKey?->company?->name ?? ('#' . ($apiKey?->company_id ?? 0)),
                            'count' => $count,
                            'last_used_at' => optional($apiKey?->last_used_at)?->toDateTimeString(),
                        ];
                    })
                    ->values();
            }

            if (! empty($companyCounts)) {
                $companiesById = Company::query()
                    ->whereIn('id', array_keys($companyCounts))
                    ->get(['id', 'name'])
                    ->keyBy('id');

                $topCompanies = collect($companyCounts)
                    ->sortDesc()
                    ->take(10)
                    ->map(function (int $count, int $companyId) use ($companiesById) {
                        $company = $companiesById->get($companyId);

                        return [
                            'id' => $companyId,
                            'name' => $company?->name ?? ('#' . $companyId),
                            'count' => $count,
                        ];
                    })
                    ->values();
            }

            $recentAccesses = $acceptedEvents->take(30)->map(function ($event) {
                $context = json_decode((string) ($event->context ?? '{}'), true);

                return [
                    'created_at' => $event->created_at,
                    'company_id' => $context['company_id'] ?? null,
                    'company_api_key_id' => $context['company_api_key_id'] ?? null,
                    'key_id' => $context['key_id'] ?? null,
                    'route' => $event->route,
                    'method' => $event->method,
                    'ip' => $event->ip,
                    'scope' => $context['scope'] ?? null,
                ];
            });

            $recentEvents = DB::table('security_events')
                ->whereIn('event', ['company_api_request_denied', 'company_api_ingest_rejected', 'company_api_key_rotated', 'company_api_key_revoked'])
                ->orderByDesc('created_at')
                ->limit(30)
                ->get();
        }

        return view('company_api_keys.index', compact('keys', 'companies', 'metrics', 'recentEvents', 'topKeys', 'topCompanies', 'recentAccesses'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'company_id' => ['required', 'exists:companies,id'],
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['required', 'string', 'max:255'],
            'allowed_ips' => ['nullable', 'string', 'max:500'],
            'allowed_asns' => ['nullable', 'string', 'max:500'],
            'allowed_client_cert_fingerprints' => ['nullable', 'string', 'max:1000'],
            'expires_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $scopes = collect(explode(',', $data['scopes']))
            ->map(fn (string $scope) => trim($scope))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $expiresDays = (int) ($data['expires_days'] ?? 365);
        $keyId = 'cmp_' . Str::lower(Str::random(20));
        $secret = Str::random(48);

        $apiKey = CompanyApiKey::create([
            'company_id' => (int) $data['company_id'],
            'name' => $data['name'],
            'key_id' => $keyId,
            'key_hash' => Hash::make($secret),
            'scopes' => $scopes,
            'allowed_ips' => trim((string) ($data['allowed_ips'] ?? '')) ?: null,
            'allowed_asns' => trim((string) ($data['allowed_asns'] ?? '')) ?: null,
            'allowed_client_cert_fingerprints' => trim((string) ($data['allowed_client_cert_fingerprints'] ?? '')) ?: null,
            'active' => true,
            'expires_at' => now()->addDays($expiresDays),
            'created_by' => $request->user()?->getAuthIdentifier(),
        ]);

        $this->securityEventLogger->log(
            'company_api_key_created',
            'medium',
            $request->user()?->getAuthIdentifier(),
            $request->ip(),
            $request->path(),
            $request->method(),
            [
                'company_id' => $apiKey->company_id,
                'company_api_key_id' => $apiKey->id,
                'key_id' => $apiKey->key_id,
                'scopes' => $scopes,
            ]
        );

        return redirect()
            ->route('company-api-keys.index')
            ->with('success', 'API key creada correctamente.')
            ->with('new_company_api_key', $keyId . '.' . $secret);
    }

    public function revoke(Request $request, CompanyApiKey $companyApiKey)
    {
        if ($companyApiKey->revoked_at !== null || ! $companyApiKey->active) {
            return redirect()->route('company-api-keys.index')->with('success', 'La API key ya estaba revocada.');
        }

        $companyApiKey->forceFill([
            'active' => false,
            'revoked_at' => now(),
        ])->save();

        $this->securityEventLogger->log(
            'company_api_key_revoked',
            'high',
            $request->user()?->getAuthIdentifier(),
            $request->ip(),
            $request->path(),
            $request->method(),
            [
                'company_id' => $companyApiKey->company_id,
                'company_api_key_id' => $companyApiKey->id,
                'key_id' => $companyApiKey->key_id,
                'source' => 'admin_ui',
            ]
        );

        return redirect()->route('company-api-keys.index')->with('success', 'API key revocada.');
    }

    public function rotate(Request $request, CompanyApiKey $companyApiKey)
    {
        $companyApiKey->forceFill([
            'active' => false,
            'revoked_at' => now(),
        ])->save();

        $newKeyId = 'cmp_' . Str::lower(Str::random(20));
        $newSecret = Str::random(48);

        $replacement = CompanyApiKey::create([
            'company_id' => $companyApiKey->company_id,
            'name' => $companyApiKey->name . '-rotated-' . now()->format('YmdHis'),
            'key_id' => $newKeyId,
            'key_hash' => Hash::make($newSecret),
            'scopes' => is_array($companyApiKey->scopes) ? $companyApiKey->scopes : [],
            'allowed_ips' => $companyApiKey->allowed_ips,
            'allowed_asns' => $companyApiKey->allowed_asns,
            'allowed_client_cert_fingerprints' => $companyApiKey->allowed_client_cert_fingerprints,
            'active' => true,
            'expires_at' => $companyApiKey->expires_at,
            'created_by' => $request->user()?->getAuthIdentifier(),
        ]);

        $this->securityEventLogger->log(
            'company_api_key_rotated',
            'high',
            $request->user()?->getAuthIdentifier(),
            $request->ip(),
            $request->path(),
            $request->method(),
            [
                'company_id' => $companyApiKey->company_id,
                'old_company_api_key_id' => $companyApiKey->id,
                'old_key_id' => $companyApiKey->key_id,
                'new_company_api_key_id' => $replacement->id,
                'new_key_id' => $replacement->key_id,
                'source' => 'admin_ui',
            ]
        );

        return redirect()
            ->route('company-api-keys.index')
            ->with('success', 'API key rotada correctamente.')
            ->with('new_company_api_key', $replacement->key_id . '.' . $newSecret);
    }
}
