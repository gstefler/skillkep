<?php

namespace App\Support;

use App\Enums\LoginMethod;

/**
 * A verified account from Microsoft Entra or Google (ADR-0005).
 *
 * - subject: the stable account id (Entra `oid`, Google `sub`), bound to the
 *   user on first login.
 * - organisation: the Entra tenant id (`tid`) or the Google Workspace domain
 *   (`hd`); null for personal Google accounts.
 */
final readonly class ExternalIdentity
{
    public function __construct(
        public LoginMethod $provider,
        public string $subject,
        public ?string $organisation,
        public ?string $email,
        public ?string $name = null,
    ) {}
}
