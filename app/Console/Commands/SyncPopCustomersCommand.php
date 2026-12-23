<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\Mikrotik\MikrotikSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncPopCustomersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pop:sync {area_code? : Kode POP spesifik (kosongkan untuk sync semua POP aktif)} {--period= : Periode YYYY-MM (default bulan berjalan)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi data PPPoE secret & active dari MikroTik RouterOS v7 POP';

    /**
     * Execute the console command.
     */
    public function handle(MikrotikSyncService $syncService): int
    {
        $areaCode = $this->argument('area_code');
        $period = $this->option('period') ?: null;

        $query = Router::query()
            ->where('is_active', true)
            ->where('router_type', Router::TYPE_POP_PPPOE)
            ->orderBy('area_code');

        if (is_string($areaCode) && trim($areaCode) !== '') {
            $query->where('area_code', strtoupper(trim($areaCode)));
        }

        $routers = $query->get();

        if ($routers->isEmpty()) {
            $this->warn('Tidak ada router POP aktif yang cocok untuk disinkronkan.');

            return self::FAILURE;
        }

        $hasError = false;

        foreach ($routers as $router) {
            $this->info("Menyinkronkan {$router->area_code} ({$router->name})...");

            try {
                $result = $syncService->syncRouter($router, null, 'scheduled', is_string($period) ? $period : null);
                $batch = $result->batch;
                $this->line(sprintf(
                    '  OK: %d secret, %d online, %d standar (%.1f%%), %d belum standar, %d migrasi MAC (%d ms)',
                    $batch->total_secrets,
                    $batch->total_active,
                    $batch->total_standard,
                    $batch->standardComplianceRate(),
                    $batch->total_non_standard,
                    $result->migratedOverridesCount,
                    $batch->duration_ms ?? 0,
                ));
            } catch (Throwable $exception) {
                $hasError = true;
                $this->error("  GAGAL [{$router->area_code}]: {$exception->getMessage()}");
            }
        }

        return $hasError ? self::FAILURE : self::SUCCESS;
    }
}
