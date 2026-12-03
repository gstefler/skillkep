<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserManagesCompanies
{
    /**
     * Only superadmins and distributor admins may pass (ADR-0008).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canManageCompanies(), 403);

        return $next($request);
    }
}
