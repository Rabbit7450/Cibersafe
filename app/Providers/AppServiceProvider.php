<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Models\Alert;
use App\Observers\AlertObserver;
use App\Services\GeoIp\AsnResolver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AsnResolver::class, function ($app) {
            return new AsnResolver((string) config('geoip.asn_db_path'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->syncFortifyHomePath();
        $this->warnIfInternalPrefixInvalid();

        Password::defaults(function () {
            return Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols();
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('company-api', function (Request $request) {
            $raw = (string) ($request->header('X-Company-Api-Key') ?: '');
            $keyId = str_contains($raw, '.') ? explode('.', $raw, 2)[0] : null;

            return Limit::perMinute(180)->by($keyId ?: $request->ip());
        });

        RateLimiter::for('company-api-ingest', function (Request $request) {
            $raw = (string) ($request->header('X-Company-Api-Key') ?: '');
            $keyId = str_contains($raw, '.') ? explode('.', $raw, 2)[0] : null;

            return Limit::perMinute(90)->by(($keyId ?: 'no-key') . '|' . $request->ip());
        });

        RateLimiter::for('web-authenticated', function (Request $request) {
            return Limit::perMinute(240)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('tickets-write', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('notifications-write', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('admin-critical', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });

        // Observers
        Alert::observe(AlertObserver::class);
    }

    private function syncFortifyHomePath(): void
    {
        config(['fortify.home' => config('routing.home_after_login', '/dashboard')]);
    }

    private function warnIfInternalPrefixInvalid(): void
    {
        $raw = env('APP_INTERNAL_PREFIX');
        if (! is_string($raw) || trim($raw, '/') === '') {
            return;
        }

        if (config('routing.internal_prefix') === '') {
            Log::warning('APP_INTERNAL_PREFIX no cumple el formato (8-64 caracteres, [a-zA-Z0-9_-]); rutas internas sin prefijo opaco.');
        }
    }
}
