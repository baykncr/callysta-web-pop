<?php

namespace Database\Factories;

use App\Models\Kelurahan;
use App\Models\Router;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Router>
 */
class RouterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $areaCode = strtoupper(fake()->unique()->lexify('POP-???'));

        return [
            'name' => 'POP '.fake()->city().' (RB5009)',
            'area_code' => $areaCode,
            'router_type' => Router::TYPE_POP_PPPOE,
            'default_kelurahan_id' => Kelurahan::factory(),
            'host' => fake()->localIpv4(),
            'rest_port' => 1414,
            'rest_use_ssl' => true,
            'rest_verify_ssl' => false,
            'rest_username' => 'api_reader',
            'rest_password' => 'secret-rest-pass',
            'ssh_port' => 1010,
            'ssh_username' => 'backup_ssh',
            'ssh_password' => 'secret-ssh-pass',
            'is_active' => true,
            'auto_backup_enabled' => true,
            'backup_frequency' => Router::FREQ_DAILY,
            'backup_day_of_week' => null,
            'backup_day_of_month' => null,
            'last_synced_at' => null,
            'last_backed_up_at' => null,
            'notes' => null,
        ];
    }
}
