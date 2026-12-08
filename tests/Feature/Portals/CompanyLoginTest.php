<?php

namespace Tests\Feature\Portals;

use App\Enums\LoginMethod;
use App\Exceptions\CompanyLoginException;
use App\Models\Company;
use App\Models\User;
use App\Services\OAuthGateway;
use App\Support\ExternalIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Tests\TestCase;

/** Microsoft 365 / Google login through the central callback (ADR-0005). */
class CompanyLoginTest extends TestCase
{
    use RefreshDatabase;

    private const TENANT = '11111111-2222-3333-4444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.microsoft.client_id' => 'ms-client',
            'services.microsoft.client_secret' => 'ms-secret',
            'services.google.client_id' => 'g-client',
            'services.google.client_secret' => 'g-secret',
        ]);
    }

    public function test_a_provisioned_user_signs_in_and_is_bound_to_the_account(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        $learner = User::factory()->learner($company)->create(['email' => 'anna@ceg.example']);

        $this->signInThroughProvider($company, $this->identity(email: 'Anna@ceg.example'))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($learner);
        $this->assertSame('microsoft', $learner->fresh()->oauth_provider);
        $this->assertSame('oid-anna', $learner->fresh()->oauth_subject);
    }

    public function test_a_bound_user_is_found_by_the_account_id_even_if_the_email_changed(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        $learner = User::factory()->learner($company)->create([
            'email' => 'anna@ceg.example',
            'oauth_provider' => 'microsoft',
            'oauth_subject' => 'oid-anna',
        ]);

        $this->signInThroughProvider($company, $this->identity(email: 'anna.kiss@ceg.example'));

        $this->assertAuthenticatedAs($learner);
    }

    public function test_an_account_from_another_tenant_is_refused(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        User::factory()->learner($company)->create(['email' => 'anna@ceg.example']);

        $this->signInThroughProvider($company, $this->identity(tenant: '99999999-2222-3333-4444-555555555555'))
            ->assertRedirect('/login')
            ->assertSessionHas('loginError');

        $this->assertGuest();
    }

    public function test_an_account_that_was_not_provisioned_is_refused(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();

        $this->signInThroughProvider($company, $this->identity(email: 'idegen@ceg.example'))
            ->assertSessionHas('loginError');

        $this->assertGuest();
    }

    public function test_a_different_account_cannot_take_over_a_bound_user(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        User::factory()->learner($company)->create([
            'email' => 'anna@ceg.example',
            'oauth_provider' => 'microsoft',
            'oauth_subject' => 'oid-anna',
        ]);

        $this->signInThroughProvider($company, $this->identity(subject: 'oid-mallory'))
            ->assertSessionHas('loginError');

        $this->assertGuest();
    }

    public function test_a_google_user_must_come_from_the_workspace_domain(): void
    {
        $company = Company::factory()->google('ceg.example')->create();
        $learner = User::factory()->learner($company)->create(['email' => 'anna@ceg.example']);

        $personal = new ExternalIdentity(LoginMethod::Google, 'sub-1', null, 'anna@ceg.example');
        $this->signInThroughProvider($company, $personal)->assertSessionHas('loginError');
        $this->assertGuest();

        $workspace = new ExternalIdentity(LoginMethod::Google, 'sub-1', 'ceg.example', 'anna@ceg.example');
        $this->signInThroughProvider($company, $workspace);
        $this->assertAuthenticatedAs($learner);
    }

    public function test_the_hand_off_only_works_in_the_browser_that_started_the_login(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        User::factory()->learner($company)->create(['email' => 'anna@ceg.example']);
        $this->mockGateway($this->identity());

        $this->onCompanyPortal($company)->get(route('company-login.redirect'));
        $state = session('company_login_state');

        $complete = $this->onRootDomain()
            ->get("/auth/microsoft/callback?state={$state}&code=abc")
            ->headers->get('Location');

        // Another browser (no state in its session) opens the hand-off link.
        $this->flushSession();
        $this->get($complete)->assertRedirect('/login')->assertSessionHas('loginError');
        $this->assertGuest();
    }

    public function test_a_state_can_be_used_only_once(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        User::factory()->learner($company)->create(['email' => 'anna@ceg.example']);
        $this->mockGateway($this->identity());

        $this->onCompanyPortal($company)->get(route('company-login.redirect'));
        $state = session('company_login_state');

        $this->onRootDomain()->get("/auth/microsoft/callback?state={$state}&code=abc")
            ->assertRedirectContains('/auth/complete?token=');
        $this->get("/auth/microsoft/callback?state={$state}&code=abc")
            ->assertRedirect('/')
            ->assertSessionHas('loginError');
    }

    public function test_a_provider_error_is_shown_on_the_login_page(): void
    {
        $company = Company::factory()->google('ceg.example')->create();
        $this->mock(OAuthGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('redirect')->andReturn(new RedirectResponse('https://accounts.google.com/o/oauth2/auth'));
            $mock->shouldReceive('identity')->andThrow(new CompanyLoginException('A Google bejelentkezés nem sikerült.'));
        });

        $this->onCompanyPortal($company)->get(route('company-login.redirect'));
        $state = session('company_login_state');
        $complete = $this->onRootDomain()->get("/auth/google/callback?state={$state}&code=abc")->headers->get('Location');

        $this->get($complete)->assertRedirect('/login')->assertSessionHas('loginError', 'A Google bejelentkezés nem sikerült.');
    }

    public function test_password_companies_have_no_provider_login(): void
    {
        $company = Company::factory()->create();

        $this->onCompanyPortal($company)->get(route('company-login.redirect'))->assertRedirect('/login');
    }

    public function test_new_users_of_provider_companies_get_no_password(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        $admin = User::factory()->companyAdmin($company)->create();

        $this->actingAs($admin)
            ->post(route('learners.store'), ['name' => 'Kiss Anna', 'email' => 'anna@ceg.example'])
            ->assertRedirect(route('learners.index'))
            ->assertInertiaFlashMissing('generatedPassword');

        $learner = User::query()->where('email', 'anna@ceg.example')->firstOrFail();
        $this->actingAs($admin)->post(route('users.password-reset', $learner))->assertStatus(422);
    }

    public function test_changing_the_tenant_unbinds_the_users(): void
    {
        $company = Company::factory()->microsoft(self::TENANT)->create();
        $learner = User::factory()->learner($company)->create(['oauth_provider' => 'microsoft', 'oauth_subject' => 'oid-anna']);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->put(route('companies.update', $company), [
                'distributor_id' => $company->distributor_id,
                'name' => $company->name,
                'email' => $company->email,
                'subdomain' => $company->subdomain,
                'login_method' => 'microsoft',
                'microsoft_tenant_id' => 'AAAAAAAA-2222-3333-4444-555555555555',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('aaaaaaaa-2222-3333-4444-555555555555', $company->fresh()->microsoft_tenant_id);
        $this->assertNull($learner->fresh()->oauth_subject);
    }

    public function test_company_login_settings_are_validated(): void
    {
        $taken = Company::factory()->create(['subdomain' => 'foglalt']);
        $admin = User::factory()->distributorAdmin()->create();
        $base = ['name' => 'Új Kft.', 'email' => 'iroda@uj.example'];

        $this->actingAs($admin)->post(route('companies.store'), [...$base, 'login_method' => 'password', 'subdomain' => 'admin'])
            ->assertSessionHasErrors('subdomain');
        $this->post(route('companies.store'), [...$base, 'login_method' => 'password', 'subdomain' => $taken->subdomain])
            ->assertSessionHasErrors('subdomain');
        $this->post(route('companies.store'), [...$base, 'login_method' => 'password', 'subdomain' => '-rossz'])
            ->assertSessionHasErrors('subdomain');
        $this->post(route('companies.store'), [...$base, 'login_method' => 'microsoft', 'microsoft_tenant_id' => 'nem-guid'])
            ->assertSessionHasErrors('microsoft_tenant_id');
        $this->post(route('companies.store'), [...$base, 'login_method' => 'google', 'google_domain' => 'gmail.com'])
            ->assertSessionHasErrors('google_domain');

        config(['services.google.client_id' => null]);
        $this->post(route('companies.store'), [...$base, 'login_method' => 'google', 'google_domain' => 'uj.example'])
            ->assertSessionHasErrors('login_method');

        $this->post(route('companies.store'), [...$base, 'login_method' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('uj-kft', Company::query()->where('name', 'Új Kft.')->value('subdomain'));
    }

    private function identity(
        string $subject = 'oid-anna',
        string $tenant = self::TENANT,
        string $email = 'anna@ceg.example',
    ): ExternalIdentity {
        return new ExternalIdentity(LoginMethod::Microsoft, $subject, $tenant, $email);
    }

    private ?MockInterface $gateway = null;

    /** Each call adds the identity the next callback returns. */
    private function mockGateway(ExternalIdentity $identity): void
    {
        // Laravel keeps the controller (and its gateway) between requests of
        // a test, so later identities are queued on the same mock.
        $this->gateway ??= $this->mock(OAuthGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('redirect')->andReturn(new RedirectResponse('https://login.example/authorize'));
        });

        $this->gateway->shouldReceive('identity')->once()->andReturn($identity);
    }

    /** The whole round trip: company subdomain → provider → callback → company subdomain. */
    private function signInThroughProvider(Company $company, ExternalIdentity $identity): TestResponse
    {
        $this->mockGateway($identity);

        $this->onCompanyPortal($company)
            ->get(route('company-login.redirect'))
            ->assertRedirect('https://login.example/authorize');
        $state = session('company_login_state');

        $complete = $this->onRootDomain()
            ->get("/auth/{$identity->provider->value}/callback?state={$state}&code=abc")
            ->assertRedirectContains("http://{$company->subdomain}.localhost/auth/complete?token=")
            ->headers->get('Location');

        return $this->onCompanyPortal($company)->get($complete);
    }
}
