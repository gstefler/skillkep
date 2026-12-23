<?php

namespace App\Services\Billing\Export;

use App\Models\BillingSetting;
use App\Models\BillingSettlement;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use App\Services\Billing\BillingFilters;
use App\Services\Billing\BillingLine;
use App\Services\Billing\BillingReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The exported documents: the filtered report, and a settlement as an
 * attachment to its invoice.
 *
 * @phpstan-import-type Totals from BillingReport
 * @phpstan-import-type CompanyRow from BillingReport
 */
class BillingExports
{
    public function __construct(private readonly BillingReport $report) {}

    public function report(User $actor, BillingFilters $filters): ExportDocument
    {
        $lines = $this->report->lines($actor, $filters);
        $totals = $this->report->totals($lines);
        $tables = [];

        if ($actor->isSuperAdmin()) {
            $tables[] = new ExportTable(
                'Disztribútorok',
                [
                    'Disztribútor' => 'text', 'Vállalkozások' => 'int', 'Egyedi tanulók' => 'int', 'Képzési részvételek' => 'int',
                    'Listaár (nettó)' => 'money', 'Kedvezmény' => 'money', 'Fizetendő nettó' => 'money', 'Fizetendő bruttó' => 'money',
                    'Kiszámlázva (nettó)' => 'money', 'Még nem számlázott (nettó)' => 'money',
                ],
                array_map(fn (array $row) => [
                    $row['name'], $row['companies'], $row['totals']['learners'], $row['totals']['participants'],
                    ...$this->amounts($row['totals']), $row['totals']['invoiced'], $row['totals']['open'] + $row['totals']['closed'],
                ], $this->report->byDistributor($actor, $lines, $filters)),
                ['Összesen', null, $totals['learners'], $totals['participants'], ...$this->amounts($totals), $totals['invoiced'], $totals['open'] + $totals['closed']],
            );
        }

        $tables[] = new ExportTable(
            'Képzések',
            [
                'Képzés' => 'text', 'Résztvevők' => 'int', 'Listaár (nettó)' => 'money', 'Kedvezmény' => 'money',
                'Fizetendő nettó' => 'money', 'Fizetendő bruttó' => 'money',
            ],
            array_map(fn (array $row) => [$row['course'], $row['totals']['participants'], ...$this->amounts($row['totals'])], $this->report->byCourse($lines)),
            ['Összesen', $totals['participants'], ...$this->amounts($totals)],
        );
        $tables[] = $this->companyTable($this->report->allCompanies($actor, $lines, $filters), $totals);
        $tables[] = $this->itemTable($lines, inPdf: false);

        return new ExportDocument('Elszámolási kimutatás', 'elszamolasi-kimutatas-'.BillingFilters::today()->format('Y-m-d'), $this->details($actor, $filters, $totals), $tables);
    }

    public function settlement(BillingSettlement $settlement): ExportDocument
    {
        $lines = $this->report->settlementLines($settlement);
        $totals = $this->report->totals($lines);

        return new ExportDocument(
            "Elszámolás – {$settlement->number()}",
            "elszamolas-{$settlement->number()}",
            array_filter([
                'Disztribútor' => $settlement->distributor_name,
                'Adószám' => $settlement->distributor_vat_id,
                'Elszámolási időszak' => $settlement->periodLabel(),
                'Számlázás alapja' => $settlement->billable_on->label(),
                'Állapot' => $settlement->status()->label(),
                'Számlaszám' => $settlement->invoice_number,
                'Számla kelte' => $settlement->invoiced_on?->format('Y. m. d.'),
                ...$this->amountDetails($totals, $settlement->vat_percent),
            ]),
            [
                $this->invoiceTable($lines, $totals),
                $this->companyTable($this->report->byCompany($lines), $totals),
                $this->itemTable($lines),
            ],
        );
    }

    /**
     * What goes on the invoice: one line per course.
     *
     * @param  Collection<int, BillingLine>  $lines
     * @param  Totals  $totals
     */
    private function invoiceTable(Collection $lines, array $totals): ExportTable
    {
        return new ExportTable(
            'Számlázási összesítő',
            [
                'Képzés' => 'text', 'Résztvevők' => 'int', 'Listaár/fő (nettó)' => 'money', 'Kedvezmény %' => 'percent',
                'Egységár/fő (nettó)' => 'money', 'Fizetendő nettó' => 'money', 'Áfa' => 'money', 'Fizetendő bruttó' => 'money',
            ],
            array_map(fn (array $row) => [
                $row['course'], $row['participants'], $row['list_price'], $row['discount_percent'],
                $row['unit_price'], $row['net'], $row['vat'], $row['gross'],
            ], $this->report->rows($lines)),
            ['Összesen', $totals['participants'], null, null, null, $totals['net'], $totals['vat'], $totals['gross']],
        );
    }

    /**
     * @param  list<CompanyRow>  $companies
     * @param  Totals  $totals
     */
    private function companyTable(array $companies, array $totals): ExportTable
    {
        $rows = [];

        foreach ($companies as $company) {
            if ($company['rows'] === []) {
                $rows[] = [$company['name'], $company['distributor'], $company['learners'], 'Nincs képzési részvétel', 0, null, null, null, 0, 0, 0, 0, null];
            }

            foreach ($company['rows'] as $row) {
                $rows[] = [
                    $company['name'], $company['distributor'], $company['learners'], $row['course'], $row['participants'],
                    implode(', ', array_map(fn (array $t) => "{$t['count']} ".mb_strtolower($t['label']), $row['training'])),
                    $row['list_price'], $row['discount_percent'], $row['list'], $row['discount'], $row['net'], $row['gross'], $row['status_label'],
                ];
            }
        }

        return new ExportTable(
            'Vállalkozások',
            [
                'Vállalkozás' => 'text', 'Disztribútor' => 'text', 'Regisztrált tanulók' => 'int', 'Képzés' => 'text',
                'Résztvevők' => 'int', 'Képzés státusza' => 'text', 'Egységár (nettó)' => 'money', 'Kedvezmény %' => 'percent',
                'Listaár (nettó)' => 'money', 'Kedvezmény' => 'money', 'Fizetendő nettó' => 'money', 'Fizetendő bruttó' => 'money',
                'Számlázási státusz' => 'text',
            ],
            $rows,
            ['Összesen', null, null, null, $totals['participants'], null, null, null, ...$this->amounts($totals), null],
        );
    }

    /** @param  Collection<int, BillingLine>  $lines */
    private function itemTable(Collection $lines, bool $inPdf = true): ExportTable
    {
        return new ExportTable(
            'Tételek',
            [
                'Tanuló' => 'text', 'Vállalkozás' => 'text', 'Képzés' => 'text', 'Dátum' => 'date', 'Képzés státusza' => 'text',
                'Egységár (nettó)' => 'money', 'Kedvezmény %' => 'percent', 'Fizetendő nettó' => 'money',
                'Számlázási státusz' => 'text', 'Elszámolás' => 'text',
            ],
            array_values($lines->map(fn (BillingLine $line) => [
                $line->learner, $line->company, $line->course,
                CarbonImmutable::instance($line->date)->setTimezone(BillingFilters::TIMEZONE), $line->item->trainingStatus()->label(),
                $line->price?->list, $line->price?->discountPercent, $line->isBillable() ? $line->price?->net : null,
                $line->status->label(), $line->item->settlement?->number(),
            ])->all()),
            inPdf: $inPdf,
        );
    }

    /**
     * @param  Totals  $totals
     * @return array<string, string>
     */
    private function details(User $actor, BillingFilters $filters, array $totals): array
    {
        $settings = BillingSetting::current();
        $all = 'Összes';

        return [
            'Disztribútor' => $actor->isSuperAdmin()
                ? ($filters->distributorId === null ? $all : (string) Distributor::query()->whereKey($filters->distributorId)->value('name'))
                : (string) $actor->distributor?->name,
            'Vállalkozás' => $filters->companyId === null ? $all : (string) Company::query()->manageableBy($actor)->whereKey($filters->companyId)->value('name'),
            'Képzés' => $filters->courseId === null ? $all : (string) Course::query()->manageableBy($actor)->whereKey($filters->courseId)->value('title'),
            'Időszak' => $filters->from === null && $filters->to === null
                ? 'Teljes időszak'
                : trim(($filters->from === null ? '' : BillingFilters::startOfDay($filters->from)->format('Y. m. d.')).' – '
                    .($filters->to === null ? '' : BillingFilters::startOfDay($filters->to)->format('Y. m. d.'))),
            'Számlázási státusz' => $filters->status?->label() ?? $all,
            'Számlázás alapja' => $settings->billable_on->label(),
            ...$this->amountDetails($totals, null),
        ];
    }

    /**
     * @param  Totals  $totals
     * @return array<string, string>
     */
    private function amountDetails(array $totals, ?int $vatPercent): array
    {
        return [
            'Fizetendő nettó' => ExportTable::format($totals['net'], 'money'),
            $vatPercent === null ? 'Áfa' : "Áfa ({$vatPercent} %)" => ExportTable::format($totals['vat'], 'money'),
            'Fizetendő bruttó' => ExportTable::format($totals['gross'], 'money'),
        ];
    }

    /**
     * @param  Totals  $totals
     * @return array{int, int, int, int}
     */
    private function amounts(array $totals): array
    {
        return [$totals['list'], $totals['discount'], $totals['net'], $totals['gross']];
    }
}
