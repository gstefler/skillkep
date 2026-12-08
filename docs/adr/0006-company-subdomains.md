# ADR-0006: Company subdomains

- Status: Accepted (built 2026-12-08)
- Date: 2026-11-20, revised 2026-12-08

## Context

With per-company login methods (ADR-0005), a shared login page would have to ask for the email first to know which method to offer. A company-specific address can show the right login straight away, with the company's own name.

## Decision

- Every login address is a subdomain of the base domain (the host of `APP_URL`, `skillkep.eu` in production):
    - `admin.skillkep.eu`: superadmins.
    - `partner.skillkep.eu`: distributor admins.
    - `<subdomain>.skillkep.eu`: one company's admins and learners, with that company's login method and name. The superadmin or the distributor admin sets the subdomain (lowercase letters, digits, hyphens; a reserved list in `config/portals.php` is excluded); a new company without one gets it from its name.
    - The bare domain has no login: it shows a short page pointing to the company addresses, and hosts the OAuth callback. `www.` redirects to it.
- Single database, no multi-tenant database split; the subdomain only selects the company. Unknown subdomains get a 404.
- Routes are not bound to domains (so Wayfinder URLs stay relative); the `ResolvePortal` middleware works out the address, refuses password logins of accounts that don't belong to it, and signs out a session used at the wrong address.
- Session cookies are host-only (`SESSION_DOMAIN` unset), so every address has its own session.
- OAuth uses one central callback URL on the bare domain, because Microsoft and Google don't allow wildcard redirect URIs. The flow keeps its state in the cache (one-time, 10 minutes) and in the starting subdomain's session; the callback hands the result back to the subdomain with a one-time token (1 minute) that is only accepted together with that session state.
- Infrastructure: wildcard DNS (`*.skillkep.eu`, Cloudflare, DNS only) and a wildcard TLS certificate through a Traefik DNS-challenge resolver; a low-priority catch-all Traefik router sends every other subdomain to the app.

## Consequences

- Emails (welcome, password reset) link to the user's own address, wherever they were sent from (`App\Services\Portals`).
- Changing a company's subdomain moves its address at once; the old one returns 404.
- Local testing works with `*.localhost` subdomains (`APP_URL=http://localhost`), which Chrome, Firefox and curl resolve without DNS setup. Feature tests send requests to the acting user's address (`Tests\TestCase::actingAs`, `onAdminPortal()`, `onCompanyPortal()`).
- Company branding (logo, colours) on its address is not built yet.

## Implementation (2026-12-08)

- `config/portals.php` (portal subdomains, reserved names), `App\Enums\PortalType`, `App\Support\Portal` (who may use an address, how they sign in), `App\Services\Portals` (host ↔ address, URLs), `App\Http\Middleware\ResolvePortal` (in the `web` group, ahead of `auth` in the priority list). The health check `/up` is outside the `web` group and answers on any host.
- Production: `APP_URL=https://skillkep.eu`; Traefik routers and the DNS-challenge resolver are described in `deploy/compose.production.yml`.
