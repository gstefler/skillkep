<?php

namespace App\Services\Billing;

use App\Enums\BillingStatus;
use App\Enums\BillingTrigger;
use App\Models\BillingItem;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The filters of the billing reports; test companies are always left out. Days are Hungarian calendar days,
 * while timestamps are stored in UTC. Unusable values are ignored.
 */
final readonly class BillingFilters
{
    public const TIMEZONE = 'Europe/Budapest';

    public function __construct(
        public ?int $distributorId = null,
        public ?int $companyId = null,
        public ?int $courseId = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?BillingStatus $status = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $id = fn (string $key): ?int => $request->integer($key) > 0 ? $request->integer($key) : null;

        return new self(
            distributorId: $id('distributor'),
            companyId: $id('company'),
            courseId: $id('course'),
            from: self::day($request->query('from')),
            to: self::day($request->query('to')),
            status: BillingStatus::tryFrom((string) $request->string('status')),
        );
    }

    /**
     * @param  Builder<BillingItem>  $query
     * @return Builder<BillingItem>
     */
    public function apply(Builder $query, BillingTrigger $trigger): Builder
    {
        $date = self::dateExpression($trigger);

        return $query
            ->withoutTestCompanies()
            ->when($this->distributorId, fn (Builder $q, int $id) => $q->where('billing_items.distributor_id', $id))
            ->when($this->companyId, fn (Builder $q, int $id) => $q->where('company_id', $id))
            ->when($this->courseId, fn (Builder $q, int $id) => $q->where('course_id', $id))
            ->when($this->from, fn (Builder $q, string $day) => $q->where($date, '>=', self::startOfDay($day)->utc()))
            ->when($this->to, fn (Builder $q, string $day) => $q->where($date, '<', self::startOfDay($day)->addDay()->utc()))
            ->when($this->status, fn (Builder $q, BillingStatus $status) => $q->withStatus($status, $trigger));
    }

    /** The day an item belongs to: when it became billable, or the enrolment while it has not. */
    public static function dateExpression(BillingTrigger $trigger): Expression
    {
        return DB::raw(match ($trigger) {
            BillingTrigger::Enrolment => 'coalesce(billable_at, enrolled_at)',
            BillingTrigger::Start => 'coalesce(billable_at, started_at, enrolled_at)',
            BillingTrigger::Completion => 'coalesce(billable_at, completed_at, enrolled_at)',
        });
    }

    /** Midnight in Hungary. Convert to UTC only after adding days, because of daylight saving. */
    public static function startOfDay(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, self::TIMEZONE)->startOfDay();
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /** @return array{distributor: int|null, company: int|null, course: int|null, from: string|null, to: string|null, status: string|null} */
    public function toArray(): array
    {
        return [
            'distributor' => $this->distributorId,
            'company' => $this->companyId,
            'course' => $this->courseId,
            'from' => $this->from,
            'to' => $this->to,
            'status' => $this->status?->value,
        ];
    }

    private static function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
