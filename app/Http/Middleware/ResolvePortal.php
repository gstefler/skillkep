<?php

namespace App\Http\Middleware;

use App\Enums\PortalType;
use App\Services\Portals;
use App\Support\Portal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Works out which login address (ADR-0006) the request came to and binds it
 * as App\Support\Portal. Unknown hosts get a 404, the bare domain only
 * serves its own page and the OAuth callback, and a signed-in user who does
 * not belong to the address is signed out.
 */
class ResolvePortal
{
    /** Paths the bare domain serves; everything else goes to its home page. */
    private const ROOT_PATHS = ['/', 'auth/*/callback'];

    public function __construct(private Portals $portals) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());

        if ($host === 'www.'.$this->portals->domain()) {
            return redirect()->away($this->portals->url(Portal::root(), $request->getRequestUri()), 301);
        }

        $portal = $this->portals->resolve($host);
        abort_if($portal === null, 404);

        app()->instance(Portal::class, $portal);

        if ($portal->type === PortalType::Root) {
            return $request->is(...self::ROOT_PATHS) ? $next($request) : redirect('/');
        }

        $user = $request->user();
        if ($user !== null && ! $portal->admits($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('loginError', 'Ezzel a fiókkal ezen a címen nem lehet belépni.');
        }

        return $next($request);
    }
}
