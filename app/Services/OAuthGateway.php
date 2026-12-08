<?php

namespace App\Services;

use App\Enums\LoginMethod;
use App\Exceptions\CompanyLoginException;
use App\Support\ExternalIdentity;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use SocialiteProviders\Microsoft\Provider as MicrosoftProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * The only place that talks to Socialite. Socialite runs stateless because
 * the flow starts on a company subdomain and ends on the central callback,
 * which have separate sessions; CompanyLoginController keeps its own state.
 */
class OAuthGateway
{
    public function __construct(private Portals $portals) {}

    /**
     * @param  string|null  $hint  The Google Workspace domain, shown as an account filter.
     */
    public function redirect(LoginMethod $method, string $state, ?string $hint = null): RedirectResponse
    {
        $parameters = ['state' => $state, 'prompt' => 'select_account'];
        if ($method === LoginMethod::Google && $hint !== null) {
            $parameters['hd'] = $hint;
        }

        return $this->driver($method)->with($parameters)->redirect();
    }

    /**
     * Exchange the callback's code for a verified identity.
     *
     * @throws CompanyLoginException
     */
    public function identity(LoginMethod $method): ExternalIdentity
    {
        $driver = $this->driver($method);

        try {
            $user = $driver->user();

            if ($driver instanceof MicrosoftProvider) {
                // The id_token's signature, issuer, audience and expiry are
                // checked by the provider.
                $claims = $driver->getClaims();

                return new ExternalIdentity(
                    provider: $method,
                    subject: (string) ($claims->oid ?? $user->getId()),
                    organisation: isset($claims->tid) ? strtolower((string) $claims->tid) : null,
                    email: $claims->email ?? $claims->preferred_username ?? $user->getEmail(),
                    name: $user->getName(),
                );
            }

            // Google: the userinfo endpoint, called with our own access token.
            $raw = $user instanceof SocialiteUser ? $user->getRaw() : [];

            if (($raw['email_verified'] ?? false) !== true) {
                throw new CompanyLoginException('A Google-fiók e-mail-címe nincs megerősítve.');
            }

            return new ExternalIdentity(
                provider: $method,
                subject: (string) $raw['sub'],
                organisation: isset($raw['hd']) ? strtolower((string) $raw['hd']) : null,
                email: $raw['email'] ?? null,
                name: $raw['name'] ?? null,
            );
        } catch (CompanyLoginException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new CompanyLoginException("A(z) {$method->label()} bejelentkezés nem sikerült. Kérjük, próbálja újra.");
        }
    }

    private function driver(LoginMethod $method): AbstractProvider
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($method->value);

        if ($method === LoginMethod::Microsoft) {
            $driver->scopes(['email']);
        }

        return $driver->stateless()->redirectUrl($this->portals->callbackUrl($method->value));
    }
}
