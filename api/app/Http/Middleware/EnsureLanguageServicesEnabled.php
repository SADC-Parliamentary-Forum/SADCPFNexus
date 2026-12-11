<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feature flag for Translation & Institutional Language Services (Translation
 * PRD §18 release gate). Disabled → the routes behave as if absent.
 */
class EnsureLanguageServicesEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('language_services.enabled'), 404);

        return $next($request);
    }
}
