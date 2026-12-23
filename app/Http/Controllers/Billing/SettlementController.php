<?php

namespace App\Http\Controllers\Billing;

use App\Enums\BillingStatus;
use App\Http\Controllers\Concerns\FlashesGeneratedPassword;
use App\Http\Controllers\Controller;
use App\Models\BillingItem;
use App\Models\BillingSetting;
use App\Models\BillingSettlement;
use App\Models\Distributor;
use App\Services\Billing\BillingFilters;
use App\Services\Billing\BillingLine;
use App\Services\Billing\BillingReport;
use App\Services\Billing\Export\BillingExports;
use App\Services\Billing\Export\DocumentRenderer;
use App\Services\Billing\SettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Closed billing periods (ADR-0010). Superadmins close, reopen and mark
 * them as invoiced; a distributor admin only reads the own ones.
 */
class SettlementController extends Controller
{
    use FlashesGeneratedPassword;

    public function index(Request $request): Response
    {
        $actor = $request->user();
        $distributorId = $actor->isSuperAdmin() ? ($request->integer('distributor') ?: null) : null;

        return Inertia::render('billing/settlements/Index', [
            'settlements' => BillingSettlement::query()
                ->visibleTo($actor)
                ->when($distributorId, fn ($query, int $id) => $query->where('distributor_id', $id))
                ->withCount('items')
                ->withSum('items as net', 'price_net')
                ->latest('id')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (BillingSettlement $settlement) => [
                    ...$this->summary($settlement),
                    'items_count' => (int) $settlement->items_count,
                    'net' => (int) $settlement->getAttribute('net'),
                ]),
            'distributors' => $actor->isSuperAdmin() ? Distributor::query()->orderBy('name')->get(['id', 'name']) : [],
            'filters' => ['distributor' => $distributorId],
        ]);
    }

    /** Pick a distributor and a period, and see what closing it would settle. */
    public function create(Request $request, BillingReport $report): Response
    {
        $filters = BillingFilters::fromRequest($request);
        $lastMonth = BillingFilters::today()->subMonthNoOverflow();
        $from = $filters->from ?? $lastMonth->startOfMonth()->toDateString();
        $to = $filters->to ?? $lastMonth->endOfMonth()->toDateString();
        $distributor = $filters->distributorId === null ? null : Distributor::query()->find($filters->distributorId);
        $settings = BillingSetting::current();

        $preview = null;

        if ($distributor !== null && $from <= $to) {
            $lines = $report->lines($request->user(), new BillingFilters($distributor->id, from: $from, to: $to, status: BillingStatus::Open));
            $before = CarbonImmutable::parse($from)->subDay()->toDateString();

            $preview = [
                'rows' => $report->rows($lines),
                'totals' => $report->totals($lines),
                'unpriced' => $lines->filter(fn (BillingLine $line) => $line->price === null)->map(fn (BillingLine $line) => $line->course)->unique()->values(),
                'earlier' => (new BillingFilters($distributor->id, to: $before, status: BillingStatus::Open))
                    ->apply(BillingItem::query(), $settings->billable_on)->count(),
            ];
        }

        return Inertia::render('billing/settlements/Create', [
            'distributors' => Distributor::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['distributor' => $distributor?->id, 'from' => $from, 'to' => $to],
            'today' => BillingFilters::today()->toDateString(),
            'preview' => $preview,
            'billableOn' => $settings->billable_on->label(),
            'vatPercent' => $settings->vat_percent,
        ]);
    }

    public function store(Request $request, SettlementService $settlements): RedirectResponse
    {
        $data = $request->validate([
            'distributor_id' => ['required', 'integer', 'exists:distributors,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.BillingFilters::today()->toDateString()],
            'expected_count' => ['required', 'integer'],
            'expected_net' => ['required', 'integer'],
        ], attributes: ['distributor_id' => 'disztribútor', 'from' => 'időszak kezdete', 'to' => 'időszak vége']);

        $settlement = $settlements->close(
            Distributor::query()->whereKey($data['distributor_id'])->firstOrFail(),
            $data['from'],
            $data['to'],
            $request->user(),
            ['count' => (int) $data['expected_count'], 'net' => (int) $data['expected_net']],
        );

        $this->flashToast("{$settlement->number()} lezárva. A számla kiállítása után rögzítse a számlaszámot.");

        return to_route('billing.settlements.show', $settlement);
    }

    public function show(Request $request, BillingSettlement $settlement, BillingReport $report): Response
    {
        $this->authorizeView($request, $settlement);

        $lines = $report->settlementLines($settlement);

        return Inertia::render('billing/settlements/Show', [
            'settlement' => [
                ...$this->summary($settlement),
                'vat_percent' => $settlement->vat_percent,
                'vat_id' => $settlement->distributor_vat_id,
                'billable_on' => $settlement->billable_on->label(),
                'closed_by' => $settlement->closedBy?->name,
                'invoiced_on_value' => $settlement->invoiced_on?->format('Y-m-d'),
            ],
            'rows' => $report->rows($lines),
            'totals' => $report->totals($lines),
            'companies' => $report->byCompany($lines),
            'items' => $lines->map(fn (BillingLine $line) => [
                'id' => $line->item->id,
                'learner' => $line->learner,
                'company' => $line->company,
                'course' => $line->course,
                'date' => CarbonImmutable::instance($line->date)->setTimezone(BillingFilters::TIMEZONE)->format('Y. m. d.'),
                'net' => $line->net(),
            ]),
            'today' => BillingFilters::today()->toDateString(),
        ]);
    }

    /** Record (or correct) the invoice issued for the settlement. */
    public function invoice(Request $request, BillingSettlement $settlement): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:100'],
            'invoiced_on' => ['required', 'date_format:Y-m-d'],
        ], attributes: ['invoice_number' => 'számlaszám', 'invoiced_on' => 'számla kelte']);

        $settlement->update($data);

        $this->flashToast("{$settlement->number()} kiszámlázva: {$settlement->invoice_number}.");

        return back();
    }

    public function destroy(BillingSettlement $settlement, SettlementService $settlements): RedirectResponse
    {
        if (! $settlements->reopen($settlement)) {
            $this->flashToast('A kiszámlázott elszámolás nem nyitható újra.', 'error');

            return back();
        }

        $this->flashToast("{$settlement->number()} újranyitva: a tételei ismét számlázandók.");

        return to_route('billing.settlements.index');
    }

    public function export(Request $request, BillingSettlement $settlement, string $format, BillingReport $report, DocumentRenderer $renderer): HttpResponse
    {
        $this->authorizeView($request, $settlement);

        return $renderer->download((new BillingExports($report))->settlement($settlement), $format);
    }

    private function authorizeView(Request $request, BillingSettlement $settlement): void
    {
        abort_unless(BillingSettlement::query()->visibleTo($request->user())->whereKey($settlement->id)->exists(), 403);
    }

    /** @return array<string, mixed> */
    private function summary(BillingSettlement $settlement): array
    {
        return [
            'id' => $settlement->id,
            'number' => $settlement->number(),
            'distributor' => $settlement->distributor_name,
            'period' => $settlement->periodLabel(),
            'closed_at' => CarbonImmutable::instance($settlement->closed_at)->setTimezone(BillingFilters::TIMEZONE)->format('Y. m. d.'),
            'invoice_number' => $settlement->invoice_number,
            'invoiced_on' => $settlement->invoiced_on?->format('Y. m. d.'),
            'status' => $settlement->status()->value,
            'status_label' => $settlement->status()->label(),
        ];
    }
}
