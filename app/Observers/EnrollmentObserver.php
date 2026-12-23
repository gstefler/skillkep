<?php

namespace App\Observers;

use App\Models\Enrollment;
use App\Services\Billing\BillingLedger;

class EnrollmentObserver
{
    public function __construct(private readonly BillingLedger $ledger) {}

    public function created(Enrollment $enrolment): void
    {
        $this->ledger->enrolled($enrolment);
    }

    public function deleted(Enrollment $enrolment): void
    {
        $this->ledger->unenrolled($enrolment->user_id, $enrolment->course_id);
    }
}
