<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminHasTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isAdmin()) {
            $hasConfirmedTwoFactor = ! empty($user->two_factor_secret)
                && ! empty($user->two_factor_confirmed_at);

            if (! $hasConfirmedTwoFactor) {
                return redirect()
                    ->route('profile.show')
                    ->withErrors([
                        'error' => 'Debes activar y confirmar 2FA para ejecutar acciones administrativas críticas.',
                    ]);
            }
        }

        return $next($request);
    }
}
