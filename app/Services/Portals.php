<?php

namespace App\Services;

use App\Enums\PortalType;
use App\Models\Company;
use App\Models\User;
use App\Support\Portal;

/**
 * Maps hosts to login addresses and back (ADR-0006). The base domain,
 * scheme and port come from APP_URL, so http://localhost gives
 * admin.localhost, partner.localhost and <company>.localhost locally.
 */
class Portals
{
    private string $scheme;

    private string $domain;

    private string $port;

    public function __construct()
    {
        $url = parse_url((string) config('app.url'));

        $this->scheme = $url['scheme'] ?? 'https';
        $this->domain = strtolower($url['host'] ?? 'localhost');
        $this->port = isset($url['port']) ? ':'.$url['port'] : '';
    }

    public function domain(): string
    {
        return $this->domain;
    }

    /**
     * The address a host belongs to, or null if it is not one of ours (an
     * unknown company subdomain, a deeper subdomain or a foreign host).
     */
    public function resolve(string $host): ?Portal
    {
        $host = strtolower($host);

        if ($host === $this->domain) {
            return Portal::root();
        }

        $suffix = '.'.$this->domain;
        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        return match ($subdomain) {
            config('portals.admin') => Portal::admin(),
            config('portals.partner') => Portal::partner(),
            default => $this->resolveCompany($subdomain),
        };
    }

    public function url(Portal $portal, string $path = '/'): string
    {
        $host = match ($portal->type) {
            PortalType::Root => $this->domain,
            PortalType::Admin => config('portals.admin').'.'.$this->domain,
            PortalType::Partner => config('portals.partner').'.'.$this->domain,
            PortalType::Company => $portal->company?->subdomain.'.'.$this->domain,
        };

        return "{$this->scheme}://{$host}{$this->port}/".ltrim($path, '/');
    }

    public function companyUrl(Company $company, string $path = '/'): string
    {
        return $this->url(Portal::company($company), $path);
    }

    /** The login page of the address the user belongs to. */
    public function loginUrlFor(User $user): string
    {
        return $this->url(Portal::for($user), '/login');
    }

    public function userUrl(User $user, string $path = '/'): string
    {
        return $this->url(Portal::for($user), $path);
    }

    /** The central OAuth redirect URI registered with Microsoft and Google. */
    public function callbackUrl(string $provider): string
    {
        return $this->url(Portal::root(), "/auth/{$provider}/callback");
    }

    private function resolveCompany(string $subdomain): ?Portal
    {
        if ($subdomain === '' || str_contains($subdomain, '.')) {
            return null;
        }

        $company = Company::query()->where('subdomain', $subdomain)->first();

        return $company === null ? null : Portal::company($company);
    }
}
