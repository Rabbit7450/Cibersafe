<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ThrottlePasswordRecovery
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();

        if (! in_array($name, ['password.email', 'password.update'], true)) {
            return $next($request);
        }

        $key = 'password-recovery:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            abort(429, 'Demasiados intentos. Espera un minuto.');
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
