<?php

namespace Database\Factories;

use App\Models\BackupLog;
use App\Models\Router;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BackupLog>
 */
class BackupLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $month = now()->format('Y-m');
        $date = now()->format('Y-m-d');

        return [
            'router_id' => Router::factory(),
            'triggered_by' => null,
            'trigger_type' => 'manual',
            'status' => 'uploaded',
            'file_name' => "KTG_{$date}.rsc",
            'local_path' => "backups/{$month}/KTG_{$date}.rsc",
            'file_size_bytes' => 48210,
            'sha256_hash' => hash('sha256', fake()->sentence()),
            'gdrive_folder_path' => "Backup-MikroTik/{$month}",
            'gdrive_file_id' => fake()->uuid(),
            'gdrive_web_url' => null,
            'gdrive_uploaded_at' => now(),
            'started_at' => now()->subSeconds(3),
            'finished_at' => now(),
            'duration_ms' => 3000,
            'error_message' => null,
        ];
    }
}
