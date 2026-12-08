# ADR-0005: Per-company login methods

- Status: Accepted (built 2026-12-08)
- Date: 2026-11-20, revised 2026-12-08

## Context

Client companies often already have Microsoft 365 or Google Workspace and would rather their employees log in with those accounts than with yet another password. Others have no identity provider. Self-registration stays off (ADR-0002).

## Decision

- Every company has exactly one login method: **email + password**, **Microsoft 365** or **Google Workspace**. The superadmin or the company's distributor admin picks it when creating or editing the company.
- Superadmins and distributor admins always sign in with a password. There is no password fallback for company users: if a provider setup breaks, the superadmin switches the company back to email + password (and resets the users' passwords).
- Only provisioned users get in: the provider account's email must belong to one of the company's users. There are no invitations and no self-registration.
- Implementation uses Socialite: `socialiteproviders/microsoft` and the built-in Google driver.
- **Microsoft 365:** one multi-tenant Entra app on the `organizations` endpoint (no personal accounts). The provider verifies the id_token's signature, issuer, audience and expiry; we then check that `tid` equals the company's tenant id and bind the user's `oid` on first login. The company's IT may need to grant admin consent, depending on its user consent settings. Publisher verification needs a Microsoft AI Cloud Partner Program account of a company; without it the consent screen shows "unverified". Client secrets expire (at most 2 years), so track the renewal.
- **Google Workspace:** an External OAuth client in production status, with only `openid email profile` (no scope verification needed). We check that `email_verified` is true and `hd` equals the company's domain, and bind `sub` on first login. Plain gmail.com accounts have no `hd` and are rejected. Brand verification is optional: without it the consent screen shows the domain instead of the app name and logo, which is fine for contracted companies, and it would need a public homepage and privacy policy (which ADR-0002 rules out for now).
- Users are matched by the bound account id first, then (unbound) by email. A bound user can't be taken over by another account with the same email.

## Consequences

- Users stay keyed by email, so switching a company's login method later is easy. Changing a company's method, tenant id or domain clears its users' bindings; they bind again on their next login.
- New users of Microsoft 365 / Google companies get a welcome email with their login address and no password, and their password can't be reset (the settings page has no password section for them).
- Columns: `companies.login_method`, `microsoft_tenant_id`, `google_domain`; `users.oauth_provider`, `oauth_subject` (unique together).
- Local testing: `http://localhost` redirect URIs are allowed by both providers; a free Azure account gives a test Entra tenant; Google `hd` needs a real Workspace (a trial is enough). Feature tests mock `App\Services\OAuthGateway`, the only class that talks to Socialite.

## Implementation (2026-12-08)

- `App\Enums\LoginMethod`; `App\Services\OAuthGateway` (Socialite, stateless) returns an `App\Support\ExternalIdentity`; `App\Services\CompanyLoginService` checks the organisation and picks or binds the user; `App\Http\Controllers\Auth\CompanyLoginController` runs the flow across hosts (see ADR-0006).
- Env: `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`. A method whose credentials are missing can't be chosen for a company.
- Redirect URIs to register: `<APP_URL>/auth/microsoft/callback` and `<APP_URL>/auth/google/callback` (in production `https://skillkep.eu/auth/…/callback`; locally `http://localhost/auth/…/callback`).
- Setup guides (Hungarian): [Microsoft 365](../guides/microsoft-365-login.md), [Google Workspace](../guides/google-workspace-login.md).
