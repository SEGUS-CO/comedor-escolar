<?php

namespace App\Http\Middleware;

use App\Support\DatabaseContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First middleware of every web request: clears app.school_id / app.user_id so nothing carries over
 * from a previous request on a reused connection. The auth provider and (Phase 1) the tenant
 * middleware set them again for this request.
 */
class ResetDatabaseContext
{
    public function handle(Request $request, Closure $next): Response
    {
        DatabaseContext::reset();

        return $next($request);
    }
}
