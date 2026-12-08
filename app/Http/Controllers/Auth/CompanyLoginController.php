<?php

namespace App\Http\Controllers\Auth;

use App\Enums\LoginMethod;
use App\Enums\PortalType;
use App\Exceptions\CompanyLoginException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyLoginService;
use App\Services\OAuthGateway;
use App\Services\Portals;
use App\Support\Portal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * Microsoft 365 / Google login for a company (ADR-0005, ADR-0006).
 *
 * Microsoft and Google don't accept wildcard redirect URIs, so the flow
 * crosses hosts, and the two hosts don't share a session:
 *
 * 1. redirect (company subdomain): stores the state in the cache (which
 *    company, which provider) and in this browser's session, then sends the
 *    user to the provider.
 * 2. callback (bare domain): takes the state from the cache (once),
 *    verifies the account and picks the user, and hands the result over
 *    through a one-time token that lives for a minute.
 * 3. complete (company subdomain): takes the token (once), checks it
 *    belongs to this company and to the state this browser started with,
 *    and signs the user in.
 */
class CompanyLoginController extends Controller
{
    private const STATE_TTL = 600;

    private const HANDOFF_TTL = 60;

    private const SESSION_KEY = 'company_login_state';

    public function __construct(
        private Portals $portals,
        private OAuthGateway $gateway,
    ) {}

    public function redirect(Request $request, Portal $portal): SymfonyRedirect
    {
        $company = $this->companyOf($portal);
        $method = $company->login_method;

        if (! $method->isOAuth()) {
            return redirect('/login');
        }

        if (! $method->isConfigured()) {
            return $this->failed("A(z) {$method->label()} bejelentkezés még nincs beállítva. Kérjük, jelezze az adminisztrátornak.");
        }

        $state = Str::random(40);
        Cache::put($this->stateKey($state), [
            'company_id' => $company->id,
            'method' => $method->value,
        ], self::STATE_TTL);
        $request->session()->put(self::SESSION_KEY, $state);

        return $this->gateway->redirect($method, $state, $company->google_domain);
    }

    public function callback(Request $request, string $provider, CompanyLoginService $logins): RedirectResponse
    {
        $state = $request->string('state')->toString();
        /** @var array{company_id: int, method: string}|null $pending */
        $pending = $state === '' ? null : Cache::pull($this->stateKey($state));
        $company = $pending === null ? null : Company::query()->find($pending['company_id']);

        if ($pending === null || $company === null || $pending['method'] !== $provider) {
            return redirect('/')->with('loginError', 'A bejelentkezési kérés lejárt vagy érvénytelen. Kérjük, kezdje újra a cége belépési címén.');
        }

        $handoff = ['company_id' => $company->id, 'state' => $state, 'user_id' => null, 'error' => null];

        try {
            if ($request->filled('error')) {
                throw new CompanyLoginException('A bejelentkezés megszakadt, vagy nem engedélyezte az alkalmazást.');
            }

            $identity = $this->gateway->identity(LoginMethod::from($provider));
            $handoff['user_id'] = $logins->resolve($company, $identity)->id;
        } catch (CompanyLoginException $e) {
            $handoff['error'] = $e->getMessage();
        }

        $token = Str::random(64);
        Cache::put($this->handoffKey($token), $handoff, self::HANDOFF_TTL);

        return redirect()->away($this->portals->companyUrl($company, '/auth/complete?token='.$token));
    }

    public function complete(Request $request, Portal $portal): RedirectResponse
    {
        $company = $this->companyOf($portal);
        $token = $request->string('token')->toString();

        /** @var array{company_id: int, state: string, user_id: int|null, error: string|null}|null $handoff */
        $handoff = $token === '' ? null : Cache::pull($this->handoffKey($token));
        $expected = $request->session()->pull(self::SESSION_KEY);

        if ($handoff === null
            || $handoff['company_id'] !== $company->id
            || ! is_string($expected)
            || ! hash_equals($expected, $handoff['state'])) {
            return $this->failed('A bejelentkezés nem sikerült. Kérjük, próbálja újra.');
        }

        if ($handoff['error'] !== null) {
            return $this->failed($handoff['error']);
        }

        $user = User::query()->find($handoff['user_id']);
        if ($user === null || ! $portal->admits($user)) {
            return $this->failed('A bejelentkezés nem sikerült. Kérjük, próbálja újra.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    private function companyOf(Portal $portal): Company
    {
        abort_unless($portal->type === PortalType::Company && $portal->company !== null, 404);

        return $portal->company;
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect('/login')->with('loginError', $message);
    }

    private function stateKey(string $state): string
    {
        return 'company-login:state:'.hash('sha256', $state);
    }

    private function handoffKey(string $token): string
    {
        return 'company-login:handoff:'.hash('sha256', $token);
    }
}
