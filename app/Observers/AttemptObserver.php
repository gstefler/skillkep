<?php

namespace App\Observers;

use App\Models\Attempt;
use App\Services\Billing\BillingLedger;

class AttemptObserver
{
    public function __construct(private readonly BillingLedger $ledger) {}

    public function created(Attempt $attempt): void
    {
        $this->ledger->attemptStarted($attempt);
    }

    public function saved(Attempt $attempt): void
    {
        if ($attempt->is_passed && ($attempt->wasRecentlyCreated || $attempt->wasChanged('is_passed'))) {
            $this->ledger->attemptPassed($attempt);
        }
    }
}
