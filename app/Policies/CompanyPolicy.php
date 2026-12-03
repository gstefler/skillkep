<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    /**
     * View, edit and delete a company, and add its learners and admins: every
     * company for a superadmin, the own distributor's companies for a
     * distributor admin (ADR-0008).
     */
    public function manage(User $user, Company $company): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isDistributorAdmin()
            && $user->distributor_id !== null
            && $user->distributor_id === $company->distributor_id;
    }
}
