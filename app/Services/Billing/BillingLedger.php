<?php

namespace App\Services\Billing;

use App\Models\Attempt;
use App\Models\BillingItem;
use App\Models\Company;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\CourseProgress;

/**
 * Keeps the billing items in step with what learners do (ADR-0010). Called
 * by the model observers, so every way of enrolling someone is covered.
 */
class BillingLedger
{
    /** One item per learner and course: enrolling again reopens the same item, it is not billed twice. */
    public function enrolled(Enrollment $enrolment): void
    {
        $user = User::query()->with('company')->find($enrolment->user_id);
        $course = Course::query()->find($enrolment->course_id);

        if ($user === null || $course === null || ! $user->isLearner() || $user->company === null) {
            return;
        }

        $item = BillingItem::query()->firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'distributor_id' => $user->company->distributor_id,
                'company_id' => $user->company->id,
                'company_name' => $user->company->name,
                'course_title' => $course->title,
                'learner_name' => $user->name,
                'learner_email' => $user->email,
                'enrolled_at' => $enrolment->created_at ?? now(),
            ],
        );

        if ($item->unenrolled_at !== null) {
            $item->update(['unenrolled_at' => null]);
        }
    }

    public function unenrolled(int $userId, int $courseId): void
    {
        BillingItem::query()
            ->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->whereNull('unenrolled_at')
            ->update(['unenrolled_at' => now()]);
    }

    /** Runs before the learner is deleted: the database removes the enrolments without model events. */
    public function learnerDeleted(User $user): void
    {
        BillingItem::query()
            ->where('user_id', $user->id)
            ->whereNull('unenrolled_at')
            ->update(['unenrolled_at' => now()]);
    }

    /**
     * Runs before a test company is deleted. Its items would lose the link
     * that keeps them out of billing, so the unsettled ones go with it.
     */
    public function testCompanyDeleted(Company $company): void
    {
        BillingItem::query()->where('company_id', $company->id)->whereNull('settlement_id')->delete();
    }

    /**
     * Runs before the course is deleted, which takes its list price and
     * discounts along: the unsettled items keep the price valid now.
     */
    public function courseDeleted(Course $course): void
    {
        $prices = PriceBook::load();

        BillingItem::query()
            ->where('course_id', $course->id)
            ->whereNull('settlement_id')
            ->get()
            ->each(function (BillingItem $item) use ($prices, $course): void {
                $price = $prices->for($item);

                $item->update([
                    'course_title' => $course->title,
                    'list_price_net' => $price?->list,
                    'discount_percent' => $price?->discountPercent,
                    'price_net' => $price?->net,
                    'unenrolled_at' => $item->unenrolled_at ?? now(),
                ]);
            });
    }

    /** The learner's first attempt at any test of the course starts the course. */
    public function attemptStarted(Attempt $attempt): void
    {
        BillingItem::query()
            ->where('user_id', $attempt->user_id)
            ->where('course_id', $attempt->test->module->course_id)
            ->whereNull('started_at')
            ->update(['started_at' => $attempt->started_at]);
    }

    /** Passing the last missing test completes the course. */
    public function attemptPassed(Attempt $attempt): void
    {
        $course = $attempt->test->module->course;

        $item = BillingItem::query()
            ->where('user_id', $attempt->user_id)
            ->where('course_id', $course->id)
            ->whereNull('completed_at')
            ->first();

        if ($item !== null && CourseProgress::for($course, $attempt->user)->isCompleted()) {
            $item->update(['completed_at' => $attempt->submitted_at ?? now()]);
        }
    }
}
