<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Course;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the access chain consistent (ADR-0007, ADR-0008):
 *
 *   distributor catalogue ⊇ company availability ⊇ learner enrolment
 *
 * Whatever is taken away at one level is taken away below it too. Attempts
 * and scores are never deleted.
 */
class CourseAccessService
{
    /**
     * Set the distributors that have the course in their catalogue. Companies
     * of a distributor that loses it lose it too.
     *
     * @param  array<int, int>  $distributorIds
     * @return int Learners whose enrolment was removed.
     */
    public function syncDistributors(Course $course, array $distributorIds): int
    {
        return DB::transaction(function () use ($course, $distributorIds): int {
            $detached = $course->distributors()->sync($distributorIds)['detached'];

            if ($detached === []) {
                return 0;
            }

            $companyIds = $course->companies()
                ->whereIn('companies.distributor_id', $detached)
                ->pluck('companies.id')
                ->map(intval(...))
                ->all();

            return $this->revokeFromCompanies($course, $companyIds);
        });
    }

    /**
     * Set which of the given reachable companies have the course. Companies
     * outside $reachableIds are left as they are.
     *
     * @param  array<int, int>  $companyIds  Must be a subset of $reachableIds.
     * @param  array<int, int>  $reachableIds
     * @return int Learners whose enrolment was removed.
     */
    public function syncCompanies(Course $course, array $companyIds, array $reachableIds): int
    {
        return DB::transaction(function () use ($course, $companyIds, $reachableIds): int {
            $assigned = $course->companies()->whereIn('companies.id', $reachableIds)->pluck('companies.id')->map(intval(...))->all();

            $toAttach = array_values(array_diff($companyIds, $assigned));
            $toDetach = array_values(array_diff($assigned, $companyIds));

            $course->companies()->attach($toAttach);

            return $this->revokeFromCompanies($course, $toDetach);
        });
    }

    /**
     * Take the course away from the companies, together with their learners'
     * enrolments.
     *
     * @param  array<int, int>  $companyIds
     * @return int Learners whose enrolment was removed.
     */
    public function revokeFromCompanies(Course $course, array $companyIds): int
    {
        if ($companyIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($course, $companyIds): int {
            $course->companies()->detach($companyIds);

            $learnerIds = $course->learners()->whereIn('users.company_id', $companyIds)->pluck('users.id');

            return $course->learners()->detach($learnerIds);
        });
    }

    /**
     * After a company moves to another distributor: drop the courses that are
     * not in the new distributor's catalogue.
     *
     * @return int Learners whose enrolment was removed.
     */
    public function pruneCompany(Company $company): int
    {
        $outside = $company->courses()
            ->whereDoesntHave('distributors', fn ($query) => $query->whereKey($company->distributor_id))
            ->get();

        return $outside->sum(fn (Course $course) => $this->revokeFromCompanies($course, [$company->id]));
    }
}
