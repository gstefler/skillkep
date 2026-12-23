<?php

namespace App\Services\Billing;

use App\Enums\BillingStatus;
use App\Enums\TrainingStatus;
use App\Enums\UserRole;
use App\Models\BillingItem;
use App\Models\BillingSetting;
use App\Models\BillingSettlement;
use App\Models\Company;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Billing reports (ADR-0010): what the distributors' learners take part in
 * and what it costs, per distributor, company and course. Everything is
 * limited to what the acting admin may see.
 *
 * @phpstan-type Totals array{participants: int, learners: int, pending: int, unpriced: int, list: int, discount: int, net: int, vat: int, gross: int, open: int, closed: int, invoiced: int}
 * @phpstan-type Row array{course: string, participants: int, training: list<array{status: string, label: string, count: int}>, list_price: int|null, discount_percent: float|null, unit_price: int|null, billable: bool, list: int, discount: int, net: int, vat: int, gross: int, status: string, status_label: string}
 * @phpstan-type CompanyRow array{id: int|null, name: string, distributor: string, learners: int, rows: list<Row>, totals: Totals}
 */
class BillingReport
{
    private readonly BillingSetting $settings;

    private readonly PriceBook $prices;

    public function __construct()
    {
        $this->settings = BillingSetting::current();
        $this->prices = PriceBook::load();
    }

    /** @return Builder<BillingItem> */
    public function query(User $actor, BillingFilters $filters): Builder
    {
        $trigger = $this->settings->billable_on;

        return $filters->apply(BillingItem::query()->visibleTo($actor), $trigger)
            ->with(['distributor:id,name', 'company:id,name', 'course:id,title', 'user:id,name', 'settlement'])
            ->orderByDesc(BillingFilters::dateExpression($trigger))
            ->orderByDesc('billing_items.id');
    }

    /**
     * Items taken out of billing only show up when they are asked for.
     *
     * @return Collection<int, BillingLine>
     */
    public function lines(User $actor, BillingFilters $filters): Collection
    {
        return $this->query($actor, $filters)
            ->when($filters->status !== BillingStatus::Excluded, fn (Builder $q) => $q->whereNull('excluded_at'))
            ->get()
            ->toBase()
            ->map($this->line(...));
    }

    /** @return Collection<int, BillingLine> */
    public function settlementLines(BillingSettlement $settlement): Collection
    {
        return $settlement->items()
            ->with(['distributor:id,name', 'settlement'])
            ->orderBy('company_name')->orderBy('course_title')->orderBy('learner_name')
            ->get()
            ->toBase()
            ->map($this->line(...));
    }

    public function line(BillingItem $item): BillingLine
    {
        $trigger = $this->settings->billable_on;

        return new BillingLine(
            item: $item,
            status: $item->status($trigger),
            price: $this->prices->for($item),
            vatPercent: $item->settlement->vat_percent ?? $this->settings->vat_percent,
            date: $item->billable_at ?? $item->getAttribute($trigger->column()) ?? $item->enrolled_at,
        );
    }

    /**
     * @param  Collection<int, BillingLine>  $lines
     * @return Totals
     */
    public function totals(Collection $lines): array
    {
        $counted = $lines->where('status', '!=', BillingStatus::Excluded);
        $net = $this->net($counted);
        $list = (int) $counted->sum(fn (BillingLine $line) => $line->list());
        $vat = $this->vat($counted);

        return [
            'participants' => $counted->count(),
            'learners' => $counted->unique(fn (BillingLine $line) => $line->learnerKey())->count(),
            'pending' => $counted->where('status', BillingStatus::Pending)->count(),
            'unpriced' => $counted->filter(fn (BillingLine $line) => $line->isBillable() && $line->price === null)->count(),
            'list' => $list,
            'discount' => $list - $net,
            'net' => $net,
            'vat' => $vat,
            'gross' => $net + $vat,
            'open' => $this->net($counted->where('status', BillingStatus::Open)),
            'closed' => $this->net($counted->where('status', BillingStatus::Closed)),
            'invoiced' => $this->net($counted->where('status', BillingStatus::Invoiced)),
        ];
    }

    /**
     * One row per course, price and billing status, so every amount on a
     * row is participants × unit price.
     *
     * @param  Collection<int, BillingLine>  $lines
     * @return list<Row>
     */
    public function rows(Collection $lines): array
    {
        return array_values($lines
            ->groupBy(fn (BillingLine $line) => implode('|', [
                $line->courseKey(), $line->price?->list, $line->price?->discountPercent, $line->price?->net, $line->status->value,
            ]))
            ->map(function (Collection $group): array {
                /** @var BillingLine $first */
                $first = $group->first();
                $list = (int) $group->sum(fn (BillingLine $line) => $line->list());
                $net = $this->net($group);
                $vat = $this->vat($group);
                $training = $group->countBy(fn (BillingLine $line) => $line->item->trainingStatus()->value);

                return [
                    'course' => $first->course,
                    'participants' => $group->count(),
                    'training' => array_values(collect(TrainingStatus::cases())
                        ->filter(fn (TrainingStatus $status) => $training->has($status->value))
                        ->map(fn (TrainingStatus $status) => [
                            'status' => $status->value,
                            'label' => $status->label(),
                            'count' => (int) $training[$status->value],
                        ])->all()),
                    'list_price' => $first->price?->list,
                    'discount_percent' => $first->price?->discountPercent,
                    'unit_price' => $first->price?->net,
                    'billable' => $first->isBillable(),
                    'list' => $list,
                    'discount' => $list - $net,
                    'net' => $net,
                    'vat' => $vat,
                    'gross' => $net + $vat,
                    'status' => $first->status->value,
                    'status_label' => $first->status->label(),
                ];
            })
            ->sortBy(fn (array $row) => mb_strtolower($row['course']))
            ->all());
    }

    /**
     * @param  Collection<int, BillingLine>  $lines
     * @return list<array{course: string, totals: Totals}>
     */
    public function byCourse(Collection $lines): array
    {
        return array_values($lines
            ->groupBy(fn (BillingLine $line) => $line->courseKey())
            ->map(fn (Collection $group) => ['course' => (string) $group->first()?->course, 'totals' => $this->totals($group)])
            ->sortBy(fn (array $row) => mb_strtolower($row['course']))
            ->all());
    }

    /**
     * Every distributor the filters allow, also the ones without items.
     *
     * @param  Collection<int, BillingLine>  $lines
     * @return list<array{id: int, name: string, companies: int, totals: Totals}>
     */
    public function byDistributor(User $actor, Collection $lines, BillingFilters $filters): array
    {
        if (! $actor->isSuperAdmin()) {
            return [];
        }

        $groups = $lines->groupBy(fn (BillingLine $line) => $line->item->distributor_id);

        return array_values(Distributor::query()
            ->when($filters->distributorId, fn ($query, int $id) => $query->whereKey($id))
            ->withCount(['companies' => fn (Builder $q) => $q->where('is_test', false)])
            ->orderBy('name')
            ->get()
            ->filter(fn (Distributor $distributor) => $filters->companyId === null || $groups->has($distributor->id))
            ->map(fn (Distributor $distributor) => [
                'id' => $distributor->id,
                'name' => $distributor->name,
                'companies' => (int) $distributor->companies_count,
                'totals' => $this->totals($groups->get($distributor->id, collect())),
            ])
            ->all());
    }

    /**
     * One entry per company; a company moved to another distributor is
     * listed under both.
     *
     * @param  Collection<int, BillingLine>  $lines
     * @return list<CompanyRow>
     */
    public function byCompany(Collection $lines): array
    {
        $learners = User::query()
            ->where('role', UserRole::Learner)
            ->whereIn('company_id', $lines->pluck('item.company_id')->filter()->unique())
            ->selectRaw('company_id, count(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id');

        return $this->sortCompanies($lines
            ->groupBy(fn (BillingLine $line) => $line->item->distributor_id.'|'.$line->companyKey())
            ->map(function (Collection $group) use ($learners): array {
                /** @var BillingLine $first */
                $first = $group->first();

                return [
                    'id' => $first->item->company_id,
                    'name' => $first->company,
                    'distributor' => $first->distributor,
                    'learners' => (int) ($learners[$first->item->company_id] ?? 0),
                    'rows' => $this->rows($group),
                    'totals' => $this->totals($group),
                ];
            })
            ->all());
    }

    /**
     * Every company the filters allow. Companies without items are listed
     * too, unless a course, period or status is picked.
     *
     * @param  Collection<int, BillingLine>  $lines
     * @return list<CompanyRow>
     */
    public function allCompanies(User $actor, Collection $lines, BillingFilters $filters): array
    {
        $rows = $this->byCompany($lines);

        if ($filters->courseId !== null || $filters->from !== null || $filters->to !== null || $filters->status !== null) {
            return $rows;
        }

        $empty = Company::query()
            ->manageableBy($actor)
            ->where('is_test', false)
            ->when($filters->distributorId, fn (Builder $query, int $id) => $query->where('distributor_id', $id))
            ->when($filters->companyId, fn (Builder $query, int $id) => $query->whereKey($id))
            ->whereNotIn('id', array_filter(array_column($rows, 'id')))
            ->with('distributor:id,name')
            ->withCount(['users as learners_count' => fn (Builder $q) => $q->where('role', UserRole::Learner)])
            ->get()
            ->map(fn (Company $company): array => [
                'id' => $company->id,
                'name' => $company->name,
                'distributor' => $company->distributor->name,
                'learners' => (int) $company->learners_count,
                'rows' => [],
                'totals' => $this->totals(collect()),
            ])
            ->all();

        return $this->sortCompanies([...$rows, ...$empty]);
    }

    /**
     * @param  array<CompanyRow>  $rows
     * @return list<CompanyRow>
     */
    private function sortCompanies(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return $rows;
    }

    /** @param  Collection<int, BillingLine>  $lines */
    private function net(Collection $lines): int
    {
        return (int) $lines->sum(fn (BillingLine $line) => $line->net());
    }

    /** @param  Collection<int, BillingLine>  $lines */
    private function vat(Collection $lines): int
    {
        return (int) $lines
            ->groupBy(fn (BillingLine $line) => $line->invoiceLineKey())
            ->sum(fn (Collection $group) => Price::vat($this->net($group), $group->first()->vatPercent ?? 0));
    }
}
