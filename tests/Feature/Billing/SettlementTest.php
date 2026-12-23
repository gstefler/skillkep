<?php

namespace Tests\Feature\Billing;

use App\Models\BillingItem;
use App\Models\BillingSettlement;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADR-0010: closing a period fixes its prices and rules out double billing. */
class SettlementTest extends TestCase
{
    use BuildsBilling, RefreshDatabase;

    private Distributor $distributor;

    private User $learner;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->distributor = Distributor::factory()->create(['discount_percent' => 10]);
        $this->learner = $this->learnerOf($this->distributor);
        $this->course = Course::factory()->enrolling($this->learner)->create(['price_net' => 1000]);
        $this->actingAs($this->superAdmin());
    }

    private function close(int $count = 1, int $net = 900): BillingSettlement
    {
        $this->post(route('billing.settlements.store'), $this->closing($this->distributor, $count, $net))->assertSessionHasNoErrors();

        return BillingSettlement::query()->latest('id')->firstOrFail();
    }

    public function test_the_preview_shows_what_would_be_closed(): void
    {
        $period = $this->closing($this->distributor, 0, 0);

        $this->get(route('billing.settlements.create', ['distributor' => $this->distributor->id, 'from' => $period['from'], 'to' => $period['to']]))
            ->assertInertia(fn ($page) => $page
                ->component('billing/settlements/Create')
                ->where('preview.totals.participants', 1)
                ->where('preview.totals.net', 900)
                ->where('preview.earlier', 0));

        BillingItem::query()->update(['enrolled_at' => now()->subYear()]);
        $this->get(route('billing.settlements.create', ['distributor' => $this->distributor->id, 'from' => $period['from'], 'to' => $period['to']]))
            ->assertInertia(fn ($page) => $page->where('preview.rows', [])->where('preview.earlier', 1));
    }

    public function test_later_price_and_discount_changes_do_not_touch_a_closed_period(): void
    {
        $settlement = $this->close();

        $this->course->update(['price_net' => 5000, 'title' => 'Átnevezett']);
        $this->distributor->update(['discount_percent' => 50]);
        $this->put(route('billing.pricing.settings'), ['billable_on' => 'completion', 'vat_percent' => 5]);
        $second = $this->learnerOf($this->distributor);
        $this->course->companies()->attach($second->company_id);
        $this->course->learners()->attach($second);
        $this->itemOf($second, $this->course)->update(['completed_at' => now()]);

        $this->get(route('billing.settlements.show', $settlement))->assertInertia(fn ($page) => $page
            ->component('billing/settlements/Show')
            ->where('rows.0.unit_price', 900)
            ->where('rows.0.discount_percent', 10)
            ->where('totals.net', 900)
            ->where('totals.gross', 1143)
            ->where('totals.closed', 900)
            ->has('items', 1));

        // 900 settled + 2500 open at the new price.
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page
            ->where('totals.closed', 900)->where('totals.open', 2500)->where('totals.net', 3400));
    }

    public function test_an_item_is_never_billed_twice(): void
    {
        $this->close();

        $this->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 900))->assertSessionHasErrors('period');
        $this->assertSame(1, BillingSettlement::query()->count());

        // Nor after enrolling the learner again.
        $this->course->learners()->detach($this->learner->id);
        $this->course->learners()->attach($this->learner->id);
        $this->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 900))->assertSessionHasErrors('period');
    }

    public function test_closing_is_refused_when_something_changed_since_the_preview(): void
    {
        $this->course->update(['price_net' => 2000]);

        $this->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 900))->assertSessionHasErrors('period');
        $this->assertSame(0, BillingSettlement::query()->count());
    }

    public function test_closing_is_refused_without_a_price_or_with_a_future_end(): void
    {
        $this->post(route('billing.settlements.store'), [...$this->closing($this->distributor, 1, 900), 'to' => now()->addWeek()->toDateString()])
            ->assertSessionHasErrors('to');

        $this->course->update(['price_net' => null]);
        $this->post(route('billing.settlements.store'), $this->closing($this->distributor, 1, 0))->assertSessionHasErrors('period');
        $this->assertSame(0, BillingSettlement::query()->count());
    }

    public function test_only_the_distributors_own_included_items_are_closed(): void
    {
        $foreign = $this->learnerOf(Distributor::factory()->create());
        $excluded = $this->learnerOf($this->distributor);
        $this->course->learners()->attach([$foreign->id, $excluded->id]);
        $this->post(route('billing.items.exclude'), ['item_ids' => [$this->itemOf($excluded, $this->course)->id], 'reason' => 'Teszt']);

        $settlement = $this->close();

        $this->assertSame([$this->learner->id], $settlement->items()->pluck('user_id')->all());
        $this->assertNull($this->itemOf($foreign, $this->course)->settlement_id);
    }

    public function test_settled_items_cannot_be_excluded(): void
    {
        $this->close();
        $item = $this->itemOf($this->learner, $this->course);

        $this->post(route('billing.items.exclude'), ['item_ids' => [$item->id], 'reason' => 'Teszt'])->assertRedirect();

        $this->assertNull($item->fresh()->excluded_at);
    }

    public function test_a_closed_period_can_be_reopened_until_it_is_invoiced(): void
    {
        $settlement = $this->close();
        $this->delete(route('billing.settlements.destroy', $settlement))->assertRedirect(route('billing.settlements.index'));
        $this->assertModelMissing($settlement);
        $this->assertNull($this->itemOf($this->learner, $this->course)->price_net);

        $settlement = $this->close();
        $this->put(route('billing.settlements.invoice', $settlement), ['invoice_number' => 'SK-2026/1', 'invoiced_on' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.invoiced', 900)->where('totals.closed', 0));

        $this->delete(route('billing.settlements.destroy', $settlement))->assertRedirect();
        $this->assertModelExists($settlement);
        $this->assertSame($settlement->id, $this->itemOf($this->learner, $this->course)->settlement_id);
    }

    public function test_a_settlement_survives_the_deletion_of_the_learner_and_the_course(): void
    {
        $settlement = $this->close();
        $this->learner->delete();
        $this->course->delete();

        $this->get(route('billing.settlements.show', $settlement))->assertInertia(fn ($page) => $page
            ->where('totals.net', 900)
            ->where('items.0.learner', $this->learner->name)
            ->where('rows.0.course', $this->course->title));
    }

    public function test_a_distributor_admin_reads_and_downloads_only_the_own_settlements(): void
    {
        $settlement = $this->close();
        $own = User::factory()->distributorAdmin($this->distributor)->create();
        $stranger = User::factory()->distributorAdmin()->create();

        $this->actingAs($own);
        $this->get(route('billing.settlements.index'))->assertInertia(fn ($page) => $page->has('settlements.data', 1)->where('settlements.data.0.net', 900));
        $this->get(route('billing.settlements.show', $settlement))->assertOk();
        $this->get(route('billing.settlements.export', [$settlement, 'xlsx']))->assertOk()->assertDownload("elszamolas-{$settlement->number()}.xlsx");
        $this->get(route('billing.settlements.export', [$settlement, 'pdf']))->assertOk();
        $this->put(route('billing.settlements.invoice', $settlement), ['invoice_number' => 'X', 'invoiced_on' => '2026-12-01'])->assertForbidden();
        $this->delete(route('billing.settlements.destroy', $settlement))->assertForbidden();

        $this->actingAs($stranger);
        $this->get(route('billing.settlements.index'))->assertInertia(fn ($page) => $page->has('settlements.data', 0));
        $this->get(route('billing.settlements.show', $settlement))->assertForbidden();
        $this->get(route('billing.settlements.export', [$settlement, 'pdf']))->assertForbidden();
    }
}
