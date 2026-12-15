<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictCrmDemo
{
    public static function isLocalRequest(Request $request): bool
    {
        return app()->environment('local', 'testing')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['127.0.0.1', 'localhost', '[::1]', '::1'], true)
            && ! $request->headers->has('Forwarded')
            && ! $request->headers->has('X-Forwarded-For');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('crm.logout')) {
            abort_if($request->user()?->disabled_at !== null || ! $request->user()?->hasPermission('crm.access'), 403);
        }

        abort_if($request->user()?->is_demo && ! self::isLocalRequest($request), 403);

        return $next($request);
    }
}
