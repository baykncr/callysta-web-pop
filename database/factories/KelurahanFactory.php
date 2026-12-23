<?php

namespace Database\Factories;

use App\Models\Kelurahan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kelurahan>
 */
class KelurahanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'category' => Kelurahan::CATEGORY_KELURAHAN,
            'name' => fake()->city(),
            'kecamatan' => fake()->citySuffix(),
            'kota_kabupaten' => fake()->city(),
            'is_active' => true,
            'notes' => null,
        ];
    }
}
