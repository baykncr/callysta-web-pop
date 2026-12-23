<?php

namespace Database\Factories;

use App\Models\Router;
use App\Models\SyncBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SyncBatch>
 */
class SyncBatchFactory extends Factory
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
            'triggered_by' => null,
            'period_month' => now()->format('Y-m'),
            'source' => 'manual',
            'status' => 'success',
            'total_secrets' => 100,
            'total_active' => 92,
            'total_standard' => 80,
            'total_non_standard' => 20,
            'started_at' => now()->subSeconds(5),
            'finished_at' => now(),
            'duration_ms' => 5000,
            'error_message' => null,
        ];
    }
}
