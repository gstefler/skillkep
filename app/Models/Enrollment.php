<?php

namespace App\Models;

use App\Observers\EnrollmentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * A learner's access to a course (course_user, ADR-0007).
 *
 * @property int $course_id
 * @property int $user_id
 * @property int|null $enrolled_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ObservedBy(EnrollmentObserver::class)]
class Enrollment extends Pivot
{
    protected $table = 'course_user';
}
