<?php

namespace Tests\Feature\Portals;

use App\Models\Company;
use App\Models\User;
use App\Services\Portals;
use App\Support\Portal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Login addresses (ADR-0006): admin., partner., <company>. and the bare domain. */
class PortalRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_signs_in_at_its_own_address_only(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $distributorAdmin = User::factory()->distributorAdmin()->create();
        $learner = User::factory()->create();

        $cases = [
            'admin' => [$superAdmin, fn () => $this->onAdminPortal()],
            'partner' => [$distributorAdmin, fn () => $this->onPartnerPortal()],
            'company' => [$learner, fn () => $this->onCompanyPortal($learner->company)],
        ];

        foreach ($cases as $portal => [$user, $go]) {
            foreach ($cases as [, $goElsewhere]) {
                $goElsewhere();
                $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

                $expected = $goElsewhere === $go;
                $this->assertSame($expected, $this->isAuthenticated(), "{$portal} user at another address");

                $this->post(route('logout'));
            }
        }
    }

    public function test_a_learner_cannot_sign_in_at_another_companys_address(): void
    {
        $learner = User::factory()->create();

        $this->onCompanyPortal(Company::factory()->create())
            ->post(route('login.store'), ['email' => $learner->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_session_used_at_the_wrong_address_is_signed_out(): void
    {
        $learner = User::factory()->create();
        $this->actingAs($learner);

        $this->onAdminPortal()->get(route('dashboard'))->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_unknown_subdomains_and_foreign_hosts_are_not_found(): void
    {
        $this->get('http://nincs-ilyen.localhost/login')->assertNotFound();
        $this->get('http://a.b.localhost/login')->assertNotFound();
        $this->get('http://example.com/login')->assertNotFound();
    }

    public function test_the_bare_domain_points_to_the_company_addresses(): void
    {
        $this->onRootDomain();

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/Welcome')
            ->where('example', 'cegnev.localhost'));

        $this->get('/login')->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/');
        $this->get('http://www.localhost/login?x=1')->assertRedirect('http://localhost/login?x=1');
    }

    public function test_the_health_check_answers_on_any_host(): void
    {
        $this->get('http://127.0.0.1/up')->assertOk();
    }

    public function test_the_login_page_shows_the_company_and_its_method(): void
    {
        $company = Company::factory()->microsoft()->create(['name' => 'Minta Kft.']);

        $this->onCompanyPortal($company)->get(route('login'))->assertInertia(fn ($page) => $page
            ->component('auth/Login')
            ->where('organisation', 'Minta Kft.')
            ->where('loginMethod', 'microsoft')
            ->where('canResetPassword', false));
    }

    public function test_password_login_is_refused_for_microsoft_and_google_companies(): void
    {
        $learner = User::factory()->learner(Company::factory()->google()->create())->create();

        $this->onCompanyPortal($learner->company)
            ->post(route('login.store'), ['email' => $learner->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_urls_follow_app_url(): void
    {
        $portals = app(Portals::class);
        $company = Company::factory()->create(['subdomain' => 'minta']);

        $this->assertSame('http://minta.localhost/login', $portals->companyUrl($company, '/login'));
        $this->assertSame('http://localhost/auth/google/callback', $portals->callbackUrl('google'));

        config(['app.url' => 'https://skillkep.eu']);
        $this->assertSame('https://admin.skillkep.eu/', app(Portals::class)->url(Portal::admin()));
    }
}
