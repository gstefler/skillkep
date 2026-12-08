<?php

namespace App\Enums;

/**
 * How the users of a company sign in (ADR-0005). A company has exactly one
 * method; superadmins and distributor admins always use a password.
 */
enum LoginMethod: string
{
    case Password = 'password';
    case Microsoft = 'microsoft';
    case Google = 'google';

    public function label(): string
    {
        return match ($this) {
            self::Password => 'E-mail-cím és jelszó',
            self::Microsoft => 'Microsoft 365',
            self::Google => 'Google Workspace',
        };
    }

    /** Whether the method signs in through an external identity provider. */
    public function isOAuth(): bool
    {
        return $this !== self::Password;
    }

    /** Whether the server has the OAuth client credentials for the method. */
    public function isConfigured(): bool
    {
        return ! $this->isOAuth()
            || (filled(config("services.{$this->value}.client_id")) && filled(config("services.{$this->value}.client_secret")));
    }

    /** @return array{value: string, label: string, available: bool} */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'available' => $this->isConfigured()];
    }
}
