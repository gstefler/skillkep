<?php

namespace App\Support;

use App\Enums\LoginMethod;
use App\Enums\PortalType;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;

/**
 * The login address of the current request (ADR-0006): which accounts may
 * use it and how they sign in. Bound in the container by ResolvePortal.
 */
final readonly class Portal
{
    public function __construct(
        public PortalType $type,
        public ?Company $company = null,
    ) {}

    public static function root(): self
    {
        return new self(PortalType::Root);
    }

    public static function admin(): self
    {
        return new self(PortalType::Admin);
    }

    public static function partner(): self
    {
        return new self(PortalType::Partner);
    }

    public static function company(Company $company): self
    {
        return new self(PortalType::Company, $company);
    }

    /** The address the given user belongs to. */
    public static function for(User $user): self
    {
        return match ($user->role) {
            UserRole::SuperAdmin => self::admin(),
            UserRole::DistributorAdmin => self::partner(),
            UserRole::CompanyAdmin, UserRole::Learner => $user->company !== null
                ? self::company($user->company)
                : self::root(),
        };
    }

    /** Whether the user may sign in and work at this address. */
    public function admits(User $user): bool
    {
        return match ($this->type) {
            PortalType::Root => false,
            PortalType::Admin => $user->isSuperAdmin(),
            PortalType::Partner => $user->isDistributorAdmin(),
            PortalType::Company => ($user->isLearner() || $user->isCompanyAdmin())
                && $this->company !== null
                && $user->company_id === $this->company->id,
        };
    }

    public function loginMethod(): ?LoginMethod
    {
        return match ($this->type) {
            PortalType::Root => null,
            PortalType::Admin, PortalType::Partner => LoginMethod::Password,
            PortalType::Company => $this->company?->login_method,
        };
    }

    public function allowsPasswordLogin(): bool
    {
        return $this->loginMethod() === LoginMethod::Password;
    }

    /**
     * Shared with every Inertia page.
     *
     * @return array{type: string, name: string|null, loginMethod: string|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'name' => match ($this->type) {
                PortalType::Root => null,
                PortalType::Admin => 'Adminisztráció',
                PortalType::Partner => 'Partnerfelület',
                PortalType::Company => $this->company?->name,
            },
            'loginMethod' => $this->loginMethod()?->value,
        ];
    }
}
