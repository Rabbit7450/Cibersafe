<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Support\SecurityEventLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = $this->loginThrottleKey($request);
            $penaltyKey = 'login-penalty:'.$throttleKey;
            $escalationGuardKey = 'login-penalty-escalation:'.$throttleKey;
            $penaltyLevel = max(0, min((int) Cache::get($penaltyKey, 0), 4));
            $decayMinutes = match ($penaltyLevel) {
                0 => 1,
                1 => 5,
                2 => 15,
                3 => 30,
                default => 60,
            };

            if (RateLimiter::tooManyAttempts($throttleKey, 5) && ! Cache::has($escalationGuardKey)) {
                $nextLevel = min($penaltyLevel + 1, 4);
                Cache::put($penaltyKey, $nextLevel, now()->addHours(12));
                Cache::put($escalationGuardKey, true, now()->addMinute());

                app(SecurityEventLogger::class)->log(
                    'security.login_penalty_escalated',
                    'high',
                    $request->user()?->id,
                    $request->ip(),
                    $request->route()?->getName(),
                    $request->method(),
                    [
                        'throttle_key' => $throttleKey,
                        'penalty_level' => $nextLevel,
                    ]
                );
            }

            return Limit::perMinutes($decayMinutes, 5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;
            $identifier = method_exists($user, 'getAuthIdentifier') ? (string) $user->getAuthIdentifier() : null;
            if ($identifier === null || $identifier === '') {
                return;
            }

            $request = request();
            if (! $request instanceof Request) {
                return;
            }

            $email = (string) data_get($user, 'email', '');
            if ($email === '') {
                return;
            }

            $prefix = Str::transliterate(Str::lower($email).'|');

            // Reset determinístico para combinaciones más probables (usuario autenticado).
            Cache::forget('login-penalty:'.$prefix.$request->ip());
            Cache::forget('login-penalty-escalation:'.$prefix.$request->ip());

            app(SecurityEventLogger::class)->log(
                'security.login_success',
                'info',
                (int) $identifier,
                $request->ip(),
                $request->route()?->getName(),
                $request->method(),
                null
            );
        });
    }

    private function loginThrottleKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());
    }
}
