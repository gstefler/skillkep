<?php

namespace Tests\Feature\Billing;

use App\Models\Attempt;
use App\Models\BillingItem;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\Module;
use App\Models\Test;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADR-0010: billing items follow enrolments and attempts, and outlive them. */
class BillingLedgerTest extends TestCase
{
    use BuildsBilling, RefreshDatabase;

    public function test_every_enrolment_becomes_an_item_of_its_own(): void
    {
        $distributor = Distributor::factory()->create();
        $learner = $this->learnerOf($distributor);
        $first = Course::factory()->availableTo($learner->company)->create();
        $second = Course::factory()->enrolling($learner)->create();

        $this->actingAs($this->superAdmin())
            ->put(route('manage.courses.learners.update', $first), ['learner_ids' => [$learner->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, BillingItem::query()->count());
        $item = $this->itemOf($learner, $first);
        $this->assertSame($distributor->id, $item->distributor_id);
        $this->assertSame($learner->company->name, $item->company_name);
        $this->assertNotNull($this->itemOf($learner, $second)->enrolled_at);
    }

    public function test_enrolling_again_does_not_create_a_second_item(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create();

        $course->learners()->detach($learner->id);
        $this->assertNotNull($this->itemOf($learner, $course)->unenrolled_at);

        $course->learners()->attach($learner->id);
        $this->assertSame(1, BillingItem::query()->count());
        $this->assertNull($this->itemOf($learner, $course)->unenrolled_at);
    }

    public function test_the_item_stays_when_the_company_loses_the_course(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create();

        $this->actingAs($this->superAdmin())
            ->put(route('manage.courses.distributors.update', $course), ['distributor_ids' => []])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $course->learners()->count());
        $this->assertNotNull($this->itemOf($learner, $course)->unenrolled_at);
    }

    public function test_the_item_stays_when_the_learner_is_deleted(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        Course::factory()->enrolling($learner)->create();

        $this->actingAs($this->superAdmin())->delete(route('learners.destroy', $learner))->assertRedirect();

        $item = BillingItem::query()->sole();
        $this->assertNull($item->user_id);
        $this->assertSame($learner->name, $item->learner_name);
        $this->assertNotNull($item->unenrolled_at);
    }

    public function test_a_deleted_course_leaves_its_price_on_unsettled_items(): void
    {
        $distributor = Distributor::factory()->create(['discount_percent' => 10]);
        $course = Course::factory()->enrolling($this->learnerOf($distributor))->create(['price_net' => 1000]);

        $this->actingAs($this->superAdmin())->delete(route('manage.courses.destroy', $course))->assertRedirect();

        $item = BillingItem::query()->sole();
        $this->assertNull($item->course_id);
        $this->assertSame(1000, $item->list_price_net);
        $this->assertSame(900, $item->price_net);
        $this->get(route('billing.index'))->assertInertia(fn ($page) => $page->where('totals.net', 900));
    }

    public function test_the_first_attempt_starts_and_the_last_passed_test_completes_the_course(): void
    {
        $learner = $this->learnerOf(Distributor::factory()->create());
        $course = Course::factory()->enrolling($learner)->create();
        $tests = collect([1, 2])->map(fn (int $order) => Test::factory()->for(Module::factory()->for($course)->create(['order' => $order]))->create());

        $pass = fn (Test $test) => Attempt::factory()->create(['user_id' => $learner->id, 'test_id' => $test->id, 'submitted_at' => null, 'is_passed' => null])
            ->update(['submitted_at' => now(), 'score' => 100, 'is_passed' => true]);

        $this->assertNull($this->itemOf($learner, $course)->started_at);

        $pass($tests[0]);
        $this->assertNotNull($this->itemOf($learner, $course)->started_at);
        $this->assertNull($this->itemOf($learner, $course)->completed_at);

        $pass($tests[1]);
        $this->assertNotNull($this->itemOf($learner, $course)->completed_at);
    }

    public function test_attempts_of_admins_are_not_billed(): void
    {
        $test = Test::factory()->for(Module::factory()->for(Course::factory()->create()))->create();

        Attempt::factory()->create(['user_id' => $this->superAdmin()->id, 'test_id' => $test->id]);

        $this->assertSame(0, BillingItem::query()->count());
    }

    public function test_a_distributor_with_items_cannot_be_deleted(): void
    {
        $distributor = Distributor::factory()->create();
        $learner = $this->learnerOf($distributor);
        Course::factory()->enrolling($learner)->create();
        $company = $learner->company;
        $learner->delete();
        $company->delete();

        $this->actingAs($this->superAdmin())->delete(route('distributors.destroy', $distributor))->assertRedirect();

        $this->assertModelExists($distributor);
        $this->assertSame($company->name, BillingItem::query()->sole()->company_name);
    }
}
