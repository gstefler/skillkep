<?php

namespace App\Models;

use App\Enums\BillingStatus;
use App\Enums\BillingTrigger;
use App\Enums\TrainingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One learner's participation in one course: the unit of billing (ADR-0010).
 * It stays when the learner is unenrolled or deleted. Prices are filled in
 * when the item is settled; until then they come from the current price list.
 *
 * @property int $id
 * @property int $distributor_id The distributor at the time of enrolment.
 * @property int|null $company_id
 * @property int|null $course_id
 * @property int|null $user_id
 * @property string $company_name
 * @property string $course_title
 * @property string $learner_name
 * @property string $learner_email
 * @property Carbon $enrolled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $unenrolled_at
 * @property Carbon|null $excluded_at
 * @property int|null $excluded_by_user_id
 * @property string|null $exclusion_reason
 * @property int|null $settlement_id
 * @property Carbon|null $billable_at
 * @property int|null $list_price_net
 * @property string|null $discount_percent
 * @property int|null $price_net
 * @property-read Distributor $distributor
 * @property-read Company|null $company
 * @property-read Course|null $course
 * @property-read User|null $user
 * @property-read BillingSettlement|null $settlement
 */
#[Fillable([
    'distributor_id', 'company_id', 'course_id', 'user_id', 'company_name', 'course_title', 'learner_name',
    'learner_email', 'enrolled_at', 'started_at', 'completed_at', 'unenrolled_at', 'excluded_at',
    'excluded_by_user_id', 'exclusion_reason', 'settlement_id', 'billable_at', 'list_price_net',
    'discount_percent', 'price_net',
])]
class BillingItem extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'unenrolled_at' => 'datetime',
            'excluded_at' => 'datetime',
            'billable_at' => 'datetime',
            'list_price_net' => 'integer',
            'discount_percent' => 'decimal:2',
            'price_net' => 'integer',
        ];
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BillingSettlement, $this> */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(BillingSettlement::class, 'settlement_id');
    }

    /**
     * Every item for a superadmin, the own ones for a distributor admin.
     *
     * @param  Builder<BillingItem>  $query
     */
    public function scopeVisibleTo(Builder $query, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->where('billing_items.distributor_id', $actor->distributor_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * Without the test companies' items. A settled item always stays: a
     * closed period does not change when its company becomes a test one.
     *
     * @param  Builder<BillingItem>  $query
     */
    public function scopeWithoutTestCompanies(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNotNull('settlement_id')
            ->orWhereDoesntHave('company', fn (Builder $company) => $company->where('is_test', true)));
    }

    /**
     * Not settled and not taken out of billing.
     *
     * @param  Builder<BillingItem>  $query
     */
    public function scopeUnsettled(Builder $query): void
    {
        $query->whereNull('settlement_id')->whereNull('excluded_at');
    }

    /** @param  Builder<BillingItem>  $query */
    public function scopeWithStatus(Builder $query, BillingStatus $status, BillingTrigger $trigger): void
    {
        match ($status) {
            BillingStatus::Pending => $query->unsettled()->whereNull($trigger->column()),
            BillingStatus::Open => $query->unsettled()->whereNotNull($trigger->column()),
            BillingStatus::Closed => $query->whereHas('settlement', fn (Builder $q) => $q->whereNull('invoiced_on')),
            BillingStatus::Invoiced => $query->whereHas('settlement', fn (Builder $q) => $q->whereNotNull('invoiced_on')),
            BillingStatus::Excluded => $query->whereNotNull('excluded_at'),
        };
    }

    public function status(BillingTrigger $trigger): BillingStatus
    {
        return match (true) {
            $this->settlement !== null => $this->settlement->status(),
            $this->excluded_at !== null => BillingStatus::Excluded,
            $this->getAttribute($trigger->column()) === null => BillingStatus::Pending,
            default => BillingStatus::Open,
        };
    }

    public function trainingStatus(): TrainingStatus
    {
        return match (true) {
            $this->completed_at !== null => TrainingStatus::Completed,
            $this->unenrolled_at !== null => TrainingStatus::Unenrolled,
            $this->started_at !== null => TrainingStatus::Started,
            default => TrainingStatus::Enrolled,
        };
    }
}
