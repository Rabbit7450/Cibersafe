<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-DNS-Prefetch-Control', 'off');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $response->headers->set(
            'Permissions-Policy',
            'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()'
        );

        if ($this->shouldApplyCsp()) {
            $styleSrc = config('security.csp_style_src', "'self' 'unsafe-inline'");
            $scriptSrc = config('security.csp_script_src', "'self' 'unsafe-inline'");

            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'self'; "
                ."base-uri 'self'; "
                ."form-action 'self'; "
                ."frame-ancestors 'self'; "
                ."object-src 'none'; "
                ."script-src {$scriptSrc}; "
                ."style-src {$styleSrc}; "
                ."img-src 'self' data: https:; "
                ."font-src 'self' data:; "
                ."connect-src 'self'; "
                ."frame-src 'self'"
            );
        }

        if (app()->environment('production')) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age='.(int) config('security.hsts_max_age', 31536000).'; includeSubDomains; preload'
            );

            if ((bool) config('security.csp_upgrade_insecure_requests', true)) {
                $csp = $response->headers->get('Content-Security-Policy');
                if ($csp === null || trim($csp) === '') {
                    $csp = "default-src 'self'";
                }

                $response->headers->set(
                    'Content-Security-Policy',
                    $csp.'; upgrade-insecure-requests'
                );
            }
        }

        if ($request->user() !== null && $request->isMethod('GET')) {
            $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    private function shouldApplyCsp(): bool
    {
        if (! (bool) config('security.enable_csp', true)) {
            return false;
        }

        if (app()->environment('local') && ! (bool) config('security.enable_csp_local', false)) {
            return false;
        }

        return true;
    }
}
