<?php

namespace App\Models;

use App\Enums\BillingStatus;
use App\Enums\BillingTrigger;
use App\Services\Billing\BillingFilters;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A closed billing period of one distributor: the basis of one invoice
 * (ADR-0010). Its items carry the prices they were closed with.
 *
 * @property int $id
 * @property int $distributor_id
 * @property string $distributor_name
 * @property string|null $distributor_vat_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property BillingTrigger $billable_on
 * @property int $vat_percent
 * @property int|null $closed_by_user_id
 * @property Carbon $closed_at
 * @property string|null $invoice_number
 * @property Carbon|null $invoiced_on
 * @property-read User|null $closedBy
 */
#[Fillable([
    'distributor_id', 'distributor_name', 'distributor_vat_id', 'period_start', 'period_end',
    'billable_on', 'vat_percent', 'closed_by_user_id', 'closed_at', 'invoice_number', 'invoiced_on',
])]
class BillingSettlement extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'billable_on' => BillingTrigger::class,
            'vat_percent' => 'integer',
            'closed_at' => 'datetime',
            'invoiced_on' => 'date',
        ];
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /** @return HasMany<BillingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(BillingItem::class, 'settlement_id');
    }

    /**
     * Every settlement for a superadmin, the own ones for a distributor admin.
     *
     * @param  Builder<BillingSettlement>  $query
     */
    public function scopeVisibleTo(Builder $query, User $actor): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($actor->isDistributorAdmin() && $actor->distributor_id !== null) {
            $query->where('distributor_id', $actor->distributor_id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    public function isInvoiced(): bool
    {
        return $this->invoiced_on !== null;
    }

    public function status(): BillingStatus
    {
        return $this->isInvoiced() ? BillingStatus::Invoiced : BillingStatus::Closed;
    }

    /** The number shown to people, e.g. ELSZ-2026-0007. */
    public function number(): string
    {
        return sprintf('ELSZ-%s-%04d', $this->closed_at->setTimezone(BillingFilters::TIMEZONE)->format('Y'), $this->id);
    }

    public function periodLabel(): string
    {
        return $this->period_start->format('Y. m. d.').' – '.$this->period_end->format('Y. m. d.');
    }
}
