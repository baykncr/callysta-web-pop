<?php

namespace Database\Factories;

use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerSnapshot>
 */
class CustomerSnapshotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->firstName();

        return [
            'sync_batch_id' => SyncBatch::factory(),
            'router_id' => Router::factory(),
            'customer_override_id' => null,
            'kelurahan_id' => Kelurahan::factory(),
            'mikrotik_id' => '*'.fake()->numerify('###'),
            'pppoe_username' => $name.'24KTG',
            'service' => 'pppoe',
            'profile' => '20Mbps',
            'remote_address' => fake()->localIpv4(),
            'caller_id' => strtoupper(fake()->macAddress()),
            'is_online' => true,
            'is_disabled' => false,
            'uptime' => '3d12h15m',
            'mikrotik_comment' => null,
            'parsed_name' => $name,
            'parsed_rt' => '02',
            'parsed_rw' => '04',
            'parsed_kelurahan_code' => 'KTG',
            'is_standard_format' => true,
            'parse_issue' => null,
            'suggested_username' => null,
            'final_name' => $name,
            'final_rt' => '02',
            'final_rw' => '04',
            'is_overridden' => false,
        ];
    }
}
