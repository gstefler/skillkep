<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Distributor;
use Illuminate\Database\Eloquent\Factories\Factory;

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
            'email' => fake()->unique()->companyEmail(),
            'vat_id' => fake()->numerify('########-#-##'),
            'phone' => fake()->phoneNumber(),
        ];
    }
}
