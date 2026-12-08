<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => UserRole::Learner,
            // Every learner belongs to a company, whose address they sign in at.
            'company_id' => Company::factory(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** A learner of the given company (a new one by default). */
    public function learner(Company|int|null $company = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Learner,
            'company_id' => $company ?? Company::factory(),
        ]);
    }

    public function companyAdmin(Company|int|null $company = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::CompanyAdmin,
            'company_id' => $company ?? Company::factory(),
        ]);
    }

    public function distributorAdmin(Distributor|int|null $distributor = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::DistributorAdmin,
            'distributor_id' => $distributor ?? Distributor::factory(),
            'company_id' => null,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::SuperAdmin, 'company_id' => null]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
