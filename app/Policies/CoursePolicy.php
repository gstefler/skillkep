<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

/**
 * Course access (ADR-0007, ADR-0008): a course is put in a distributor's
 * catalogue, made available to its companies, and learners of those
 * companies get access only when enrolled one by one.
 */
class CoursePolicy
{
    /**
     * Open the course content: enrolled learners of a company the published
     * course is available to. Superadmins and company admins may preview what
     * they manage; distributors have no access to course content.
     */
    public function view(User $user, Course $course): bool
    {
        if ($user->isLearner()) {
            return $course->is_published
                && $course->isAvailableTo($user->company_id)
                && $course->learners()->whereKey($user->id)->exists();
        }

        if ($user->isDistributorAdmin()) {
            return false;
        }

        return $this->manage($user, $course);
    }

    /**
     * See the course in the management screens and enrol learners: every
     * course for a superadmin, the own catalogue for a distributor admin,
     * the courses available to the own company for a company admin.
     */
    public function manage(User $user, Course $course): bool
    {
        return match (true) {
            $user->isSuperAdmin() => true,
            $user->isDistributorAdmin() => $course->isInCatalogueOf($user->distributor_id),
            $user->isCompanyAdmin() => $course->isAvailableTo($user->company_id),
            default => false,
        };
    }

    /** Make the course available to companies: superadmins and the distributors that have it. */
    public function assignCompanies(User $user, Course $course): bool
    {
        return $user->isSuperAdmin()
            || ($user->isDistributorAdmin() && $course->isInCatalogueOf($user->distributor_id));
    }

    /**
     * Create a course from scratch or by ZIP upload (ADR-0009): superadmins
     * only for now. Widen this together with edit() to let other admins author.
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Change the course content: data, modules, materials, tests and
     * questions (ADR-0009). Superadmins only for now; kept apart from
     * administer() so authoring can be opened up without also handing out
     * publishing, deletion and catalogue placement.
     */
    public function edit(User $user, Course $course): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Import a module's test questions from a JSON file: superadmins only,
     * even if authoring is opened up to other admins later.
     */
    public function importTests(User $user, Course $course): bool
    {
        return $user->isSuperAdmin() && $this->edit($user, $course);
    }

    /** Publish, delete, and put in distributor catalogues: superadmins only. */
    public function administer(User $user, Course $course): bool
    {
        return $user->isSuperAdmin();
    }
}
