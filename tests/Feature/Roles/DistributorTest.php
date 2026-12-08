<?php

namespace Tests\Feature\Roles;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Course;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ADR-0008: distributors manage only the companies they own, and pass on
 * only the courses in their catalogue.
 */
class DistributorTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_creates_updates_and_deletes_a_distributor(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('distributors.store'), [
            'name' => 'Tudásháló Kft.',
            'email' => 'iroda@tudashalo.example',
        ])->assertRedirect();

        $distributor = Distributor::query()->where('name', 'Tudásháló Kft.')->firstOrFail();

        $this->actingAs($superAdmin)
            ->put(route('distributors.update', $distributor), ['name' => 'Tudásháló Zrt.', 'email' => 'iroda@tudashalo.example'])
            ->assertRedirect(route('distributors.show', $distributor));
        $this->assertSame('Tudásháló Zrt.', $distributor->fresh()->name);

        $this->actingAs($superAdmin)->delete(route('distributors.destroy', $distributor))
            ->assertRedirect(route('distributors.index'));
        $this->assertModelMissing($distributor);
    }

    public function test_every_management_page_opens_for_a_superadmin_and_a_distributor_admin(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $company = Company::factory()->for($admin->distributor)->create();
        $course = Course::factory()->availableTo($company)->create();

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('distributors.index'))->assertInertia(fn ($page) => $page->component('distributors/Index'));
        $this->get(route('distributors.create'))->assertInertia(fn ($page) => $page->component('distributors/Create'));
        $this->get(route('distributors.show', $admin->distributor))
            ->assertInertia(fn ($page) => $page->component('distributors/Show')->has('companies', 1)->has('admins', 1)->has('courses', 1));
        $this->get(route('distributors.edit', $admin->distributor))->assertInertia(fn ($page) => $page->component('distributors/Edit'));
        $this->get(route('companies.create', ['distributor' => $admin->distributor_id]))
            ->assertInertia(fn ($page) => $page->component('companies/Create')->where('selectedDistributorId', $admin->distributor_id));
        $this->get(route('companies.edit', $company))->assertInertia(fn ($page) => $page->component('companies/Edit')->has('distributors', 1));
        $this->get(route('admins.create', ['distributor' => $admin->distributor_id]))
            ->assertInertia(fn ($page) => $page->component('admins/Create')->where('selectedRole', UserRole::DistributorAdmin->value));
        $this->get(route('manage.courses.show', $course))
            ->assertInertia(fn ($page) => $page->has('distributors', 1)->has('companies', 1)->where('canPreview', true));

        $this->actingAs($admin);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('organisation', $admin->distributor->name)
            ->where('stats.companies', 1)
            ->where('stats.distributors', null));
        $this->get(route('companies.create'))->assertInertia(fn ($page) => $page->where('distributors', []));
        $this->get(route('companies.show', $company))->assertInertia(fn ($page) => $page->component('companies/Show')->has('courses', 1));
        $this->get(route('admins.create'))->assertInertia(fn ($page) => $page
            ->component('admins/Create')
            ->has('companies', 1)
            ->where('distributors', [])
            ->where('ownDistributor', $admin->distributor->name));
        $this->get(route('learners.create'))->assertInertia(fn ($page) => $page->has('companies', 1));
    }

    public function test_a_distributor_with_companies_or_admins_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $withCompany = Company::factory()->create()->distributor;
        $withAdmin = User::factory()->distributorAdmin()->create()->distributor;

        $this->actingAs($superAdmin)->delete(route('distributors.destroy', $withCompany))->assertRedirect();
        $this->actingAs($superAdmin)->delete(route('distributors.destroy', $withAdmin))->assertRedirect();

        $this->assertModelExists($withCompany);
        $this->assertModelExists($withAdmin);
    }

    public function test_distributor_admins_cannot_reach_distributors_or_course_administration(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $course = Course::factory()->inCatalogueOf($admin->distributor)->create();

        $this->actingAs($admin)->get(route('distributors.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('distributors.show', $admin->distributor_id))->assertForbidden();
        $this->actingAs($admin)->get(route('manage.courses.uploads.create'))->assertForbidden();
        $this->actingAs($admin)->patch(route('manage.courses.publish', $course))->assertForbidden();
        $this->actingAs($admin)->put(route('manage.courses.distributors.update', $course), ['distributor_ids' => []])->assertForbidden();
    }

    public function test_a_distributor_admin_sees_and_opens_only_the_own_companies(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();

        $this->actingAs($admin)->get(route('companies.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('companies.data', 1)
                ->where('companies.data.0.id', $own->id)
                ->where('distributors', []));

        $this->actingAs($admin)->get(route('companies.show', $own))->assertOk();
        $this->actingAs($admin)->get(route('companies.show', $foreign))->assertForbidden();
        $this->actingAs($admin)->get(route('companies.edit', $foreign))->assertForbidden();
        $this->actingAs($admin)->put(route('companies.update', $foreign), ['name' => 'X', 'email' => 'x@x.example'])->assertForbidden();
        $this->actingAs($admin)->delete(route('companies.destroy', $foreign))->assertForbidden();
        $this->assertModelExists($foreign);
    }

    public function test_a_company_created_by_a_distributor_admin_belongs_to_the_own_distributor(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $other = Distributor::factory()->create();

        $this->actingAs($admin)->post(route('companies.store'), [
            'login_method' => 'password',
            'name' => 'Nagy Kft.',
            'email' => 'iroda@nagy.example',
            'distributor_id' => $other->id,
        ])->assertSessionHasErrors('distributor_id');

        $this->actingAs($admin)->post(route('companies.store'), [
            'login_method' => 'password',
            'name' => 'Nagy Kft.',
            'email' => 'iroda@nagy.example',
        ])->assertRedirect();

        $this->assertSame($admin->distributor_id, Company::query()->where('name', 'Nagy Kft.')->value('distributor_id'));
    }

    public function test_a_distributor_admin_adds_admins_to_the_own_organisation_only(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();
        $otherDistributor = Distributor::factory()->create();

        $this->actingAs($admin)->post(route('admins.store'), [
            'name' => 'Idegen Admin',
            'email' => 'idegen@example.com',
            'role' => UserRole::CompanyAdmin->value,
            'company_id' => $foreign->id,
        ])->assertSessionHasErrors('company_id');

        $this->actingAs($admin)->post(route('admins.store'), [
            'name' => 'Cég Admin',
            'email' => 'ceg@example.com',
            'role' => UserRole::CompanyAdmin->value,
            'company_id' => $own->id,
        ])->assertRedirect(route('admins.index'));

        // The distributor sent by a distributor admin is ignored: colleagues
        // always join the own distributor.
        $this->actingAs($admin)->post(route('admins.store'), [
            'name' => 'Társ Admin',
            'email' => 'tars@example.com',
            'role' => UserRole::DistributorAdmin->value,
            'distributor_id' => $otherDistributor->id,
        ])->assertRedirect(route('admins.index'));

        $companyAdmin = User::query()->where('email', 'ceg@example.com')->firstOrFail();
        $this->assertTrue($companyAdmin->isCompanyAdmin());
        $this->assertSame($own->id, $companyAdmin->company_id);

        $colleague = User::query()->where('email', 'tars@example.com')->firstOrFail();
        $this->assertTrue($colleague->isDistributorAdmin());
        $this->assertSame($admin->distributor_id, $colleague->distributor_id);
        $this->assertNull(User::query()->where('email', 'idegen@example.com')->first());
    }

    public function test_the_admin_list_shows_only_the_own_organisation(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $colleague = User::factory()->distributorAdmin($admin->distributor)->create();
        $companyAdmin = User::factory()->companyAdmin(Company::factory()->for($admin->distributor)->create())->create();
        User::factory()->distributorAdmin()->create();
        User::factory()->companyAdmin()->create();
        User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get(route('admins.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('admins.data', 3)
                ->where('admins.data', fn ($admins) => collect($admins)->pluck('id')->sort()->values()->all()
                    === collect([$admin->id, $colleague->id, $companyAdmin->id])->sort()->values()->all()));
    }

    public function test_a_distributor_admin_manages_only_the_own_learners_and_admins(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $ownCompany = Company::factory()->for($admin->distributor)->create();
        $ownLearner = User::factory()->learner($ownCompany)->create();
        $ownCompanyAdmin = User::factory()->companyAdmin($ownCompany)->create();
        $foreignLearner = User::factory()->learner()->create();
        $foreignCompanyAdmin = User::factory()->companyAdmin()->create();
        $foreignDistributorAdmin = User::factory()->distributorAdmin()->create();

        $this->actingAs($admin)->get(route('learners.index'))
            ->assertInertia(fn ($page) => $page->has('learners.data', 1)->where('learners.data.0.id', $ownLearner->id));

        $this->actingAs($admin)->get(route('learners.show', $ownLearner))->assertOk();
        $this->actingAs($admin)->get(route('learners.show', $foreignLearner))->assertForbidden();

        $this->actingAs($admin)->post(route('users.password-reset', $ownCompanyAdmin))->assertRedirect();
        $this->actingAs($admin)->post(route('users.password-reset', $foreignLearner))->assertForbidden();
        $this->actingAs($admin)->post(route('users.password-reset', $foreignCompanyAdmin))->assertForbidden();
        $this->actingAs($admin)->delete(route('admins.destroy', $foreignDistributorAdmin))->assertForbidden();

        $this->actingAs($admin)->delete(route('admins.destroy', $ownCompanyAdmin))->assertRedirect();
        $this->assertModelMissing($ownCompanyAdmin);
    }

    public function test_a_distributor_admin_creates_learners_in_the_own_companies_only(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();

        $this->actingAs($admin)->post(route('learners.store'), [
            'name' => 'Tóth Anna', 'email' => 'anna@example.com', 'company_id' => $foreign->id,
        ])->assertSessionHasErrors('company_id');

        $this->actingAs($admin)->post(route('learners.store'), [
            'name' => 'Tóth Anna', 'email' => 'anna@example.com', 'company_id' => $own->id,
        ])->assertRedirect(route('learners.index'));

        $this->assertSame($own->id, User::query()->where('email', 'anna@example.com')->value('company_id'));
    }

    public function test_a_distributor_admin_sees_only_the_catalogue_and_cannot_open_course_content(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $inCatalogue = Course::factory()->inCatalogueOf($admin->distributor)->create();
        $elsewhere = Course::factory()->availableTo(Company::factory()->create())->create();

        $this->actingAs($admin)->get(route('manage.courses.index'))
            ->assertInertia(fn ($page) => $page
                ->has('courses.data', 1)
                ->where('courses.data.0.id', $inCatalogue->id)
                ->where('canCreate', false));

        $this->actingAs($admin)->get(route('manage.courses.show', $inCatalogue))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canAdminister', false)
                ->where('canAssignCompanies', true)
                ->where('canPreview', false)
                ->where('distributors', []));
        $this->actingAs($admin)->get(route('manage.courses.show', $elsewhere))->assertForbidden();

        // Distributors have no access to course content.
        $this->actingAs($admin)->get(route('courses.show', $inCatalogue))->assertForbidden();
    }

    public function test_a_distributor_admin_passes_catalogue_courses_on_to_the_own_companies_only(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();
        $course = Course::factory()->inCatalogueOf($admin->distributor)->inCatalogueOf($foreign->distributor)->create();
        $notInCatalogue = Course::factory()->create();

        $this->actingAs($admin)
            ->put(route('manage.courses.companies.update', $course), ['company_ids' => [$own->id, $foreign->id]])
            ->assertSessionHasErrors('company_ids');
        $this->assertSame(0, $course->companies()->count());

        $this->actingAs($admin)
            ->put(route('manage.courses.companies.update', $notInCatalogue), ['company_ids' => [$own->id]])
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('manage.courses.companies.update', $course), ['company_ids' => [$own->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame([$own->id], $course->companies()->pluck('companies.id')->all());
    }

    public function test_a_distributor_admin_saving_companies_leaves_other_distributors_alone(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();
        $course = Course::factory()->availableTo($own)->availableTo($foreign)->create();

        $this->actingAs($admin)
            ->put(route('manage.courses.companies.update', $course), ['company_ids' => []])
            ->assertSessionHasNoErrors();

        $this->assertSame([$foreign->id], $course->companies()->pluck('companies.id')->all());
    }

    public function test_a_distributor_admin_enrols_learners_of_the_own_companies(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $own = Company::factory()->for($admin->distributor)->create();
        $foreign = Company::factory()->create();
        $ownLearner = User::factory()->learner($own)->create();
        $foreignLearner = User::factory()->learner($foreign)->create();
        $course = Course::factory()->availableTo($own)->availableTo($foreign)->create();

        $this->actingAs($admin)
            ->put(route('manage.courses.learners.update', $course), ['learner_ids' => [$ownLearner->id, $foreignLearner->id]])
            ->assertSessionHasErrors('learner_ids');

        $this->actingAs($admin)
            ->put(route('manage.courses.learners.update', $course), ['learner_ids' => [$ownLearner->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$ownLearner->id], $course->learners()->pluck('users.id')->all());
    }

    public function test_removing_a_course_from_a_catalogue_takes_it_from_the_companies_and_learners(): void
    {
        $keep = Company::factory()->create();
        $drop = Company::factory()->create();
        $staying = User::factory()->learner($keep)->create();
        $leaving = User::factory()->learner($drop)->create();
        $course = Course::factory()->enrolling($staying)->enrolling($leaving)->create();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->put(route('manage.courses.distributors.update', $course), ['distributor_ids' => [$keep->distributor_id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$keep->distributor_id], $course->distributors()->pluck('distributors.id')->all());
        $this->assertSame([$keep->id], $course->companies()->pluck('companies.id')->all());
        $this->assertSame([$staying->id], $course->learners()->pluck('users.id')->all());
    }

    public function test_the_superadmin_cannot_give_a_course_to_a_company_outside_the_catalogue(): void
    {
        $company = Company::factory()->create();
        $course = Course::factory()->create();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->put(route('manage.courses.companies.update', $course), ['company_ids' => [$company->id]])
            ->assertSessionHasErrors('company_ids');

        $this->assertSame(0, $course->companies()->count());
    }

    public function test_moving_a_company_to_another_distributor_drops_courses_outside_the_new_catalogue(): void
    {
        $company = Company::factory()->create();
        $learner = User::factory()->learner($company)->create();
        $newDistributor = Distributor::factory()->create();
        $dropped = Course::factory()->enrolling($learner)->create();
        $kept = Course::factory()->enrolling($learner)->inCatalogueOf($newDistributor)->create();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->put(route('companies.update', $company), [
                'subdomain' => $company->subdomain,
                'login_method' => 'password',
                'name' => $company->name,
                'email' => $company->email,
                'distributor_id' => $newDistributor->id,
            ])
            ->assertRedirect(route('companies.show', $company));

        $this->assertSame($newDistributor->id, $company->fresh()->distributor_id);
        $this->assertSame([$kept->id], $company->courses()->pluck('courses.id')->all());
        $this->assertSame([$kept->id], $learner->courses()->pluck('courses.id')->all());
        $this->assertFalse($dropped->isAvailableTo($company->id));
    }

    public function test_a_distributor_admin_cannot_move_a_company(): void
    {
        $admin = User::factory()->distributorAdmin()->create();
        $company = Company::factory()->for($admin->distributor)->create();

        $this->actingAs($admin)
            ->put(route('companies.update', $company), [
                'subdomain' => $company->subdomain,
                'login_method' => 'password',
                'name' => $company->name,
                'email' => $company->email,
                'distributor_id' => Distributor::factory()->create()->id,
            ])
            ->assertSessionHasErrors('distributor_id');

        $this->assertSame($admin->distributor_id, $company->fresh()->distributor_id);
    }
}
