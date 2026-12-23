<?php

namespace Database\Factories;

use App\Models\CustomerOverride;
use App\Models\Kelurahan;
use App\Models\Router;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerOverride>
 */
class CustomerOverrideFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'router_id' => Router::factory(),
            'pppoe_username' => fake()->unique()->userName(),
            'caller_id' => strtoupper(fake()->macAddress()),
            'display_name' => fake()->name(),
            'rt' => str_pad((string) fake()->numberBetween(1, 15), 2, '0', STR_PAD_LEFT),
            'rw' => str_pad((string) fake()->numberBetween(1, 10), 2, '0', STR_PAD_LEFT),
            'kelurahan_id' => Kelurahan::factory(),
            'suggested_username' => null,
            'migrated_to_username' => null,
            'migrated_at' => null,
            'is_verified' => false,
            'notes' => null,
            'updated_by' => null,
        ];
    }
}
