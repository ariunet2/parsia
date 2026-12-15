<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RequireCrmApiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(DB::table('crm_api_settings')->where('id', 1)->value('enabled'), 503);

        return $next($request);
    }
}
