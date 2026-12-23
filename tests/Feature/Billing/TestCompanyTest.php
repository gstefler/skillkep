<?php

namespace Tests\Feature\Billing;

use App\Models\BillingItem;
use App\Models\BillingSettlement;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADR-0010: a test company is used like any other, but is never billed. */
class TestCompanyTest extends TestCase
{
    use BuildsBilling, RefreshDatabase;

    private Distributor $distributor;

    private User $real;

    private User $tester;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->distributor = Distributor::factory()->create();
        $this->real = $this->learnerOf($this->distributor);
        $this->tester = $this->learnerOf($this->distributor);
        $this->tester->company->update(['is_test' => true]);
        $this->course = Course::factory()->enrolling($this->real)->enrolling($this->tester)->create(['price_net' => 1000]);
    }

    /** @return array<string, mixed> */
    private function form(Company $company): array
    {
        return $company->only(['name', 'email', 'vat_id', 'phone', 'subdomain']) + ['login_method' => 'password'];
    }

    public function test_reports_leave_test_companies_out_for_every_admin(): void
    {
        foreach ([$this->superAdmin(), User::factory()->distributorAdmin($this->distributor)->create()] as $admin) {
            $this->actingAs($admin);
            $this->get(route('billing.index'))->assertInertia(fn ($page) => $page
                ->where('totals.participants', 1)
                ->where('totals.net', 1000)
                ->where('companiesCount', 1)
                ->has('options.companies', 1));
            $this->get(route('billing.companies'))->assertInertia(fn ($page) => $page
                ->has('companyRows', 1)->where('companyRows.0.id', $this->real->company_id));
            $this->get(route('billing.items'))->assertInertia(fn ($page) => $page->has('items.data', 1));
            $this->get(route('billing.items', ['company' => $this->tester->company_id]))->assertInertia(fn ($page) => $page->has('items.data', 0));
        }

        $this->actingAs($this->superAdmin())->get(route('billing.index'))
            ->assertInertia(fn ($page) => $page->where('distributorRows.0.companies', 1));
    }

    public function test_closing_skips_the_items_of_a_test_company(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 1000))
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->real->id], BillingSettlement::query()->sole()->items()->pluck('user_id')->all());
    }

    public function test_a_closed_period_does_not_change_when_its_company_becomes_a_test_one(): void
    {
        $this->actingAs($this->superAdmin())->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 1000));
        $this->real->company->update(['is_test' => true]);

        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.closed', 1000));
    }

    public function test_the_superadmin_switches_it_on_and_off(): void
    {
        $company = $this->real->company;
        $form = [...$this->form($company), 'distributor_id' => $this->distributor->id];
        $this->actingAs($this->superAdmin());

        $this->put(route('companies.update', $company), [...$form, 'is_test' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($company->fresh()->is_test);

        $this->put(route('companies.update', $company), $form)->assertSessionHasNoErrors();
        $this->assertTrue($company->fresh()->is_test);

        $this->put(route('companies.update', $company), [...$form, 'is_test' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($company->fresh()->is_test);
    }

    public function test_a_distributor_admin_cannot_take_a_company_out_of_billing(): void
    {
        $company = $this->real->company;
        $this->actingAs(User::factory()->distributorAdmin($this->distributor)->create());

        $this->put(route('companies.update', $company), [...$this->form($company), 'is_test' => 1])->assertSessionHasErrors('is_test');
        $this->put(route('companies.update', $company), $this->form($company))->assertSessionHasNoErrors();
        $this->assertFalse($company->fresh()->is_test);

        // Nor does an ordinary save switch it off.
        $test = $this->tester->company;
        $this->put(route('companies.update', $test), $this->form($test))->assertSessionHasNoErrors();
        $this->assertTrue($test->fresh()->is_test);
    }

    public function test_deleting_a_test_company_does_not_make_its_items_billable(): void
    {
        $company = $this->tester->company;
        $this->tester->delete();
        $company->delete();

        $this->assertSame([$this->real->id], BillingItem::query()->pluck('user_id')->all());
    }
}
