<?php

namespace Database\Factories;

use App\Enums\LoginMethod;
use App\Models\Company;
use App\Models\Distributor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'distributor_id' => Distributor::factory(),
            'name' => fake()->unique()->company(),
            'subdomain' => Str::lower(Str::random(4)).'-'.fake()->unique()->numberBetween(1000, 999999),
            'login_method' => LoginMethod::Password,
            'email' => fake()->unique()->companyEmail(),
            'vat_id' => fake()->numerify('########-#-##'),
            'phone' => fake()->phoneNumber(),
        ];
    }

    /** Users sign in with Microsoft 365 accounts of the given Entra tenant. */
    public function microsoft(string $tenantId = '11111111-2222-3333-4444-555555555555'): static
    {
        return $this->state(fn (array $attributes) => [
            'login_method' => LoginMethod::Microsoft,
            'microsoft_tenant_id' => $tenantId,
        ]);
    }

    /** Users sign in with Google accounts of the given Workspace domain. */
    public function google(string $domain = 'ceg.example'): static
    {
        return $this->state(fn (array $attributes) => [
            'login_method' => LoginMethod::Google,
            'google_domain' => $domain,
        ]);
    }
}
