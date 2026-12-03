<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;

class UserPolicy
{
    /**
     * Whether $actor may view, reset the password of, or delete $target
     * (ADR-0008). Nobody manages their own account here.
     *
     * - Superadmins manage every account but other superadmins (those are
     *   created with the artisan command only).
     * - Distributor admins manage the other admins of their distributor, and
     *   the admins and learners of their distributor's companies.
     * - Company admins manage the learners of their own company.
     */
    public function manage(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }

        return match ($actor->role) {
            UserRole::SuperAdmin => $target->role !== UserRole::SuperAdmin,
            UserRole::DistributorAdmin => $this->inDistributor($actor, $target),
            UserRole::CompanyAdmin => $target->isLearner()
                && $actor->company_id !== null
                && $actor->company_id === $target->company_id,
            UserRole::Learner => false,
        };
    }

    private function inDistributor(User $actor, User $target): bool
    {
        if ($actor->distributor_id === null) {
            return false;
        }

        return match ($target->role) {
            UserRole::DistributorAdmin => $target->distributor_id === $actor->distributor_id,
            UserRole::CompanyAdmin, UserRole::Learner => $target->company_id !== null
                && Company::query()
                    ->whereKey($target->company_id)
                    ->where('distributor_id', $actor->distributor_id)
                    ->exists(),
            UserRole::SuperAdmin => false,
        };
    }
}
