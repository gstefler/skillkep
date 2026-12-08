<?php

namespace App\Http\Controllers;

use App\Enums\PortalType;
use App\Services\Portals;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * The bare domain has no login of its own: it tells people to use their
     * company's address (ADR-0006). Every login address goes to the dashboard.
     */
    public function __invoke(Request $request, Portal $portal, Portals $portals): Response|RedirectResponse
    {
        if ($portal->type !== PortalType::Root) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth/Welcome', [
            'example' => 'cegnev.'.$portals->domain(),
            'error' => $request->session()->get('loginError'),
        ]);
    }
}
