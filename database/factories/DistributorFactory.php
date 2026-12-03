<?php

namespace Database\Factories;

use App\Models\Distributor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Distributor>
 */
class DistributorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Partner',
            'email' => fake()->unique()->companyEmail(),
            'vat_id' => fake()->numerify('########-#-##'),
            'phone' => fake()->phoneNumber(),
        ];
    }
}
