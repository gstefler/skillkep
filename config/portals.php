<?php

/*
|--------------------------------------------------------------------------
| Login addresses (ADR-0006)
|--------------------------------------------------------------------------
|
| The base domain comes from APP_URL (https://skillkep.eu in production,
| http://localhost locally). Superadmins sign in at admin.<domain>,
| distributor admins at partner.<domain>, and every company's users at
| <subdomain>.<domain>. The bare domain only hosts the OAuth callback and a
| short page pointing to the company addresses.
|
*/

return [

    'admin' => env('PORTAL_ADMIN_SUBDOMAIN', 'admin'),

    'partner' => env('PORTAL_PARTNER_SUBDOMAIN', 'partner'),

    // Subdomains no company may take: the two portals above, and names that
    // other services on the same wildcard DNS use or might use.
    'reserved' => [
        'admin', 'partner', 'www', 'api', 'app', 'auth', 'login', 'sso', 'oauth',
        'mail', 'smtp', 'imap', 'mailpit', 'static', 'cdn', 'assets', 'hls',
        'manage', 'manage67', 'dokploy', 'traefik', 'dbadmin', 'pgweb', 'db', 'status', 'v1', 'v2', 'dev',
        'staging', 'test', 'demo', 'help', 'support', 'docs', 'blog',
    ],

];
