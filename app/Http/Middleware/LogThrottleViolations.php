<?php

namespace App\Http\Middleware;

use App\Support\SecurityEventLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogThrottleViolations
{
    public function __construct(private readonly SecurityEventLogger $securityEventLogger)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() === 429) {
            $this->securityEventLogger->log(
                'security.throttle_blocked',
                'high',
                $request->user()?->id,
                $request->ip(),
                $request->route()?->getName(),
                $request->method(),
                [
                    'path' => $request->path(),
                    'retry_after' => $response->headers->get('Retry-After'),
                ]
            );
        }

        return $response;
    }
}
