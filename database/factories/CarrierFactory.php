<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Carrier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Carrier>
 */
class CarrierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'country_id' => 'es',
            'phone' => fake()->numerify('1###'),
            'website' => fake()->url(),
        ];
    }
}
