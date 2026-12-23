<?php

namespace Tests\Feature\Billing;

use App\Models\BillingItem;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use App\Services\Billing\BillingFilters;

trait BuildsBilling
{
    protected function superAdmin(): User
    {
        return User::factory()->superAdmin()->create();
    }

    protected function learnerOf(Distributor $distributor): User
    {
        return User::factory()->learner(Company::factory()->for($distributor)->create())->create();
    }

    protected function itemOf(User $learner, Course $course): BillingItem
    {
        return BillingItem::query()->where('user_id', $learner->id)->where('course_id', $course->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    protected function closing(Distributor $distributor, int $count, int $net): array
    {
        return [
            'distributor_id' => $distributor->id,
            'from' => BillingFilters::today()->subMonth()->toDateString(),
            'to' => BillingFilters::today()->toDateString(),
            'expected_count' => $count,
            'expected_net' => $net,
        ];
    }
}
