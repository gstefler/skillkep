<?php

namespace App\Enums;

/**
 * The four account types (ADR-0008). Learners and company admins belong to a
 * company, distributor admins to a distributor, superadmins to neither.
 */
enum UserRole: string
{
    case Learner = 'learner';
    case CompanyAdmin = 'company_admin';
    case DistributorAdmin = 'distributor_admin';
    case SuperAdmin = 'superadmin';

    public function label(): string
    {
        return match ($this) {
            self::Learner => 'Tanuló',
            self::CompanyAdmin => 'Cégadminisztrátor',
            self::DistributorAdmin => 'Disztribútor-adminisztrátor',
            self::SuperAdmin => 'Szuperadminisztrátor',
        };
    }

    /** @return array{value: string, label: string} */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label()];
    }
}
