<?php

namespace App\Enums;

/** Which login address a request came to (ADR-0006). */
enum PortalType: string
{
    /** The bare domain: OAuth callback and a pointer to the company addresses. */
    case Root = 'root';

    /** admin.<domain>: superadmins. */
    case Admin = 'admin';

    /** partner.<domain>: distributor admins. */
    case Partner = 'partner';

    /** <subdomain>.<domain>: one company's admins and learners. */
    case Company = 'company';
}
