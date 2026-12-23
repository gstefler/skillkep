<?php

namespace App\Services\Certificates;

use App\Models\Course;
use App\Models\Module;
use App\Models\User;
use App\Services\Billing\BillingFilters;
use App\Services\CourseProgress;
use Carbon\CarbonImmutable;

/**
 * What a certificate states (ADR-0011). Nothing is stored: it is read from
 * the learner's attempts whenever the certificate is downloaded.
 */
readonly class Certificate
{
    public function __construct(
        public string $learner,
        public string $course,
        public string $distributor,
        public CarbonImmutable $completedAt,
        public int $score,
    ) {}

    /** Null until the learner has passed every test of the course; admins previewing a course never get one. */
    public static function for(Course $course, User $user): ?self
    {
        if (! $user->isLearner() || $user->company === null || ! CourseProgress::for($course, $user)->isCompleted()) {
            return null;
        }

        $testIds = $course->modules->map(fn (Module $module) => $module->test?->id)->filter()->values();

        $passed = $user->attempts()
            ->whereIn('test_id', $testIds)
            ->where('is_passed', true)
            ->orderBy('submitted_at')
            ->get(['test_id', 'submitted_at', 'score'])
            ->groupBy('test_id');

        // The course was completed when the last missing test was first passed.
        $completedAt = $passed->map(fn ($attempts) => $attempts->first()?->submitted_at)->max();

        return new self(
            learner: $user->name,
            course: $course->title,
            distributor: $user->company->distributor->name,
            completedAt: CarbonImmutable::instance($completedAt)->setTimezone(BillingFilters::TIMEZONE),
            // The final exam is the last test of the course; its best passed result counts.
            score: (int) $passed->get($testIds->last())?->max('score'),
        );
    }
}
