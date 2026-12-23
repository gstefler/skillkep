<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingTrigger;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** ADR-0010: prices, discounts, reports, filters, exports and who sees them. */
class BillingReportTest extends TestCase
{
    use BuildsBilling, RefreshDatabase;

    public function test_totals_use_the_list_price_the_discount_and_vat(): void
    {
        $distributor = Distributor::factory()->create(['discount_percent' => 10]);
        $anna = $this->learnerOf($distributor);
        $bela = $this->learnerOf($distributor);
        Course::factory()->enrolling($anna)->enrolling($bela)->create(['title' => 'A képzés', 'price_net' => 96800]);
        $security = Course::factory()->enrolling($anna)->create(['title' => 'B képzés', 'price_net' => 224700]);
        // A course discount replaces the general one.
        $distributor->courseDiscounts()->attach($security, ['discount_percent' => 25]);

        // 2 × 87 120 + 168 525
        $this->actingAs($this->superAdmin())->get(route('billing.index'))->assertInertia(fn ($page) => $page
            ->component('billing/Index')
            ->where('totals.participants', 3)
            ->where('totals.learners', 2)
            ->where('totals.list', 418300)
            ->where('totals.net', 342765)
            ->where('totals.discount', 75535)
            // VAT is rounded per course: 47 044.8 + 45 501.75
            ->where('totals.vat', 92547)
            ->where('totals.gross', 435312)
            ->where('totals.open', 342765)
            ->where('distributorRows.0.companies', 2)
            ->has('courseRows', 2)
            ->where('courseRows.0.totals.participants', 2));

        $this->get(route('billing.companies', ['company' => $anna->company_id]))->assertInertia(fn ($page) => $page
            ->has('companyRows', 1)
            ->where('companyRows.0.learners', 1)
            ->has('companyRows.0.rows', 2)
            ->where('companyRows.0.rows.0.unit_price', 87120)
            ->where('companyRows.0.rows.1.discount_percent', 25)
            ->where('companyRows.0.rows.1.net', 168525)
            ->where('companyRows.0.rows.1.status', 'open'));
    }

    public function test_a_distributor_admin_sees_only_the_own_data_and_cannot_change_anything(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = $this->learnerOf($admin->distributor);
        $foreign = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($own)->enrolling($foreign)->create(['price_net' => 1000]);
        $foreignItem = $this->itemOf($foreign, $course);

        $this->actingAs($admin);
        $this->get(route('billing.index', ['distributor' => $foreignItem->distributor_id]))
            ->assertInertia(fn ($page) => $page->where('totals.participants', 0));
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page
            ->where('totals.participants', 1)
            ->where('distributorRows', [])
            ->where('options.distributors', []));
        $this->get(route('billing.companies'))->assertInertia(fn ($page) => $page->has('companyRows', 1)->where('companyRows.0.id', $own->company_id));
        $this->get(route('billing.items'))->assertInertia(fn ($page) => $page->has('items.data', 1)->where('items.data.0.learner', $own->name));

        $this->get(route('billing.pricing.index'))->assertForbidden();
        $this->put(route('billing.pricing.prices'), ['prices' => []])->assertForbidden();
        $this->put(route('billing.pricing.settings'), [])->assertForbidden();
        $this->get(route('billing.pricing.discounts.edit', $admin->distributor))->assertForbidden();
        $this->put(route('billing.pricing.discounts.update', $admin->distributor), [])->assertForbidden();
        $this->post(route('billing.items.exclude'), ['item_ids' => [$foreignItem->id], 'reason' => 'x'])->assertForbidden();
        $this->post(route('billing.items.restore'), ['item_ids' => [$foreignItem->id]])->assertForbidden();
        $this->get(route('billing.settlements.create'))->assertForbidden();
        $this->post(route('billing.settlements.store'), $this->closing($admin->distributor, 1, 1000))->assertForbidden();
    }

    public function test_company_admins_and_learners_have_no_billing_pages(): void
    {
        $company = Company::factory()->create();

        foreach ([User::factory()->companyAdmin($company)->create(), User::factory()->learner($company)->create()] as $user) {
            $this->actingAs($user);
            $this->get(route('billing.index'))->assertForbidden();
            $this->get(route('billing.settlements.index'))->assertForbidden();
            $this->get(route('billing.export', 'xlsx'))->assertForbidden();
        }
    }

    public function test_the_billing_trigger_decides_what_is_billable(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create(['price_net' => 1000]);
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->put(route('billing.pricing.settings'), ['billable_on' => 'completion', 'vat_percent' => 27])
            ->assertSessionHasNoErrors();
        $this->assertSame(BillingTrigger::Completion, BillingSetting::current()->billable_on);
        $this->assertSame(1, BillingSetting::query()->count());

        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page
            ->where('totals.participants', 1)->where('totals.pending', 1)->where('totals.net', 0));

        $this->itemOf($learner, $course)->update(['completed_at' => now()]);
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.pending', 0)->where('totals.net', 1000));
    }

    public function test_the_period_filter_uses_hungarian_days(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create();
        // 1 December 00:30 in Budapest is still 30 November in UTC.
        $this->itemOf($learner, $course)->update(['enrolled_at' => '2026-11-30 23:30:00']);

        $count = fn (string $from, string $to) => (new BillingReport)
            ->lines($this->superAdmin(), new BillingFilters(from: $from, to: $to))->count();

        $this->assertSame(0, $count('2026-11-01', '2026-11-30'));
        $this->assertSame(1, $count('2026-12-01', '2026-12-31'));
        $this->assertSame(1, $count('2026-12-01', '2026-12-01'));
    }

    public function test_excluded_items_leave_the_totals_and_can_be_restored(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create(['price_net' => 1000]);
        $item = $this->itemOf($learner, $course);

        $this->actingAs($this->superAdmin());
        $this->post(route('billing.items.exclude'), ['item_ids' => [$item->id]])->assertSessionHasErrors('reason');
        $this->post(route('billing.items.exclude'), ['item_ids' => [$item->id], 'reason' => 'Teszt'])->assertSessionHasNoErrors();

        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.participants', 0)->where('totals.net', 0));
        $this->get(route('billing.items', ['status' => 'excluded']))
            ->assertInertia(fn ($page) => $page->has('items.data', 1)->where('items.data.0.exclusion_reason', 'Teszt'));

        $this->post(route('billing.items.restore'), ['item_ids' => [$item->id]]);
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.net', 1000));
    }

    public function test_the_superadmin_sets_prices_and_discounts(): void
    {
        $distributor = Distributor::factory()->create();
        $course = Course::factory()->create();
        $other = Course::factory()->create();

        $this->actingAs($this->superAdmin());
        $this->get(route('billing.pricing.index'))->assertInertia(fn ($page) => $page->component('billing/Pricing')->has('courses', 2));
        $this->put(route('billing.pricing.prices'), ['prices' => [
            ['id' => $course->id, 'price_net' => 96800],
            ['id' => $other->id, 'price_net' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(96800, $course->fresh()->price_net);
        $this->assertNull($other->fresh()->price_net);

        $this->put(route('billing.pricing.discounts.update', $distributor), ['discount_percent' => 101, 'courses' => []])
            ->assertSessionHasErrors('discount_percent');
        $this->put(route('billing.pricing.discounts.update', $distributor), [
            'discount_percent' => 12.5,
            'courses' => [['id' => $course->id, 'discount_percent' => 0], ['id' => $other->id, 'discount_percent' => null]],
        ])->assertRedirect(route('billing.pricing.index'));
        $this->assertSame('12.50', $distributor->fresh()->discount_percent);

        // 0% is a discount of its own; an empty field is not.
        $this->get(route('billing.pricing.discounts.edit', $distributor))->assertInertia(fn ($page) => $page
            ->component('billing/Discounts')
            ->where('courses', fn ($courses) => collect($courses)->pluck('discount_percent', 'id')->all() == [$course->id => 0, $other->id => null]));
    }

    public function test_the_report_can_be_downloaded_as_excel_and_pdf(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $learner->update(['name' => '=1+1 Őrsi Űrhajó']);
        Course::factory()->enrolling($learner)->create(['price_net' => 96800]);
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->get(route('billing.export', 'xlsx'))->assertOk()->assertDownload();
        $pdf = $this->get(route('billing.export', 'pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->get('/billing/reports/export/csv')->assertNotFound();

        $document = (new BillingExports(new BillingReport))->report($superAdmin, new BillingFilters);
        $path = (new DocumentRenderer)->xlsx($document);
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        $this->assertSame(['Adatok', 'Disztribútorok', 'Képzések', 'Vállalkozások', 'Tételek'], array_keys($sheets));
        $this->assertSame('=1+1 Őrsi Űrhajó', $sheets['Tételek'][1][0]);
        $this->assertEquals(96800, $sheets['Tételek'][1][7]);
        $this->assertSame(1, BillingItem::query()->count());
    }
}
