<?php

namespace App\Http\Controllers\Billing;

use App\Enums\BillingStatus;
use App\Http\Controllers\Controller;
use App\Models\BillingItem;
use App\Models\BillingSetting;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use App\Services\Billing\BillingFilters;
use App\Services\Billing\BillingReport;
use App\Services\Billing\Export\BillingExports;
use App\Services\Billing\Export\DocumentRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Billing reports (ADR-0010): everything for a superadmin, the own companies
 * for a distributor admin. The reports only read.
 */
class ReportController extends Controller
{
    public function __construct(private readonly BillingReport $report) {}

    /** Totals per distributor and per course. */
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $filters = BillingFilters::fromRequest($request);
        $lines = $this->report->lines($actor, $filters);

        return Inertia::render('billing/Index', [
            ...$this->shared($actor, $filters),
            'totals' => $this->report->totals($lines),
            'companiesCount' => Company::query()->manageableBy($actor)->where('is_test', false)
                ->when($filters->distributorId, fn ($query, int $id) => $query->where('distributor_id', $id))
                ->when($filters->companyId, fn ($query, int $id) => $query->whereKey($id))
                ->count(),
            'distributorRows' => $this->report->byDistributor($actor, $lines, $filters),
            'courseRows' => $this->report->byCourse($lines),
        ]);
    }

    /** The courses of each company, with learners, prices and billing status. */
    public function companies(Request $request): Response
    {
        $actor = $request->user();
        $filters = BillingFilters::fromRequest($request);

        return Inertia::render('billing/Companies', [
            ...$this->shared($actor, $filters),
            'companyRows' => $this->report->allCompanies($actor, $this->report->lines($actor, $filters), $filters),
        ]);
    }

    /** Every participation as an item of its own. */
    public function items(Request $request): Response
    {
        $actor = $request->user();
        $filters = BillingFilters::fromRequest($request);

        $items = $this->report->query($actor, $filters)
            ->paginate(50)
            ->withQueryString()
            ->through(function (BillingItem $item): array {
                $line = $this->report->line($item);

                return [
                    'id' => $item->id,
                    'learner' => $line->learner,
                    'email' => $item->learner_email,
                    'learner_deleted' => $item->user_id === null,
                    'company' => $line->company,
                    'distributor' => $line->distributor,
                    'course' => $line->course,
                    'date' => CarbonImmutable::instance($line->date)->setTimezone(BillingFilters::TIMEZONE)->format('Y. m. d.'),
                    'training' => $item->trainingStatus()->value,
                    'training_label' => $item->trainingStatus()->label(),
                    'list_price' => $line->price?->list,
                    'discount_percent' => $line->price?->discountPercent,
                    'unit_price' => $line->price?->net,
                    'status' => $line->status->value,
                    'status_label' => $line->status->label(),
                    'exclusion_reason' => $item->exclusion_reason,
                    'settlement' => $item->settlement === null ? null : [
                        'id' => $item->settlement->id,
                        'number' => $item->settlement->number(),
                    ],
                ];
            });

        return Inertia::render('billing/Items', [
            ...$this->shared($actor, $filters),
            'items' => $items,
        ]);
    }

    public function export(Request $request, string $format, DocumentRenderer $renderer): HttpResponse
    {
        return $renderer->download(
            (new BillingExports($this->report))->report($request->user(), BillingFilters::fromRequest($request)),
            $format,
        );
    }

    /**
     * The filters and their options, the same on every report.
     *
     * @return array<string, mixed>
     */
    private function shared(User $actor, BillingFilters $filters): array
    {
        $settings = BillingSetting::current();

        return [
            'filters' => $filters->toArray(),
            'options' => [
                'distributors' => $actor->isSuperAdmin() ? Distributor::query()->orderBy('name')->get(['id', 'name']) : [],
                'companies' => Company::query()->manageableBy($actor)->where('is_test', false)
                    ->when($filters->distributorId, fn ($query, int $id) => $query->where('distributor_id', $id))
                    ->orderBy('name')->get(['id', 'name']),
                'courses' => Course::query()->manageableBy($actor)->orderBy('title')->get(['id', 'title']),
                'statuses' => array_map(fn (BillingStatus $status) => $status->toOption(), BillingStatus::cases()),
            ],
            'billableOn' => $settings->billable_on->label(),
        ];
    }
}
