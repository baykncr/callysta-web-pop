<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\Backup\RouterBackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupPopRoutersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pop:backup {area_code? : Kode POP/Korporat spesifik (kosongkan untuk semua router aktif dengan auto-backup)} {--now : Jalankan langsung tanpa Laravel Queue} {--force : Abaikan jadwal mingguan/bulanan dan backup semua router yang cocok}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backup konfigurasi MikroTik .rsc (show-sensitive) via SSH ke lokal & Google Drive';

    /**
     * Execute the console command.
     */
    public function handle(RouterBackupService $backupService): int
    {
        $areaCode = $this->argument('area_code');
        $runNow = (bool) $this->option('now');
        $force = (bool) $this->option('force');
        $explicitTarget = is_string($areaCode) && trim($areaCode) !== '';

        $query = Router::query()
            ->where('is_active', true)
            ->orderBy('area_code');

        if ($explicitTarget) {
            $query->where('area_code', strtoupper(trim($areaCode)));
        } else {
            $query->where('auto_backup_enabled', true);
        }

        $routers = $query->get();

        if ($routers->isEmpty()) {
            $this->warn('Tidak ada router yang cocok untuk di-backup.');

            return self::FAILURE;
        }

        $today = now();
        $hasError = false;

        foreach ($routers as $router) {
            if (! $router->hasSshCredentials()) {
                $this->warn("  LEWATI [{$router->area_code}]: Kredensial SSH belum diisi.");

                continue;
            }

            if (! $explicitTarget && ! $force && ! $router->isBackupDueOn($today)) {
                $this->line("  LEWATI [{$router->area_code}]: Jadwal {$router->backupScheduleLabel()}, belum jatuh tempo hari ini.");

                continue;
            }

            if ($runNow) {
                $this->info("Menjalankan backup langsung {$router->area_code} ({$router->name})...");
                try {
                    $log = $backupService->runBackupNow($router, null, 'scheduled');
                    $this->line(sprintf(
                        '  OK [%s]: %s (%s) — status: %s',
                        $router->area_code,
                        $log->file_name ?? '-',
                        $log->formattedFileSize() ?? '-',
                        $log->status,
                    ));
                } catch (Throwable $exception) {
                    $hasError = true;
                    $this->error("  GAGAL [{$router->area_code}]: {$exception->getMessage()}");
                }
            } else {
                $log = $backupService->dispatchQueuedBackup($router, null, 'scheduled');
                $this->info("  QUEUED [{$router->area_code}]: {$log->file_name} (BackupLog #{$log->id})");
            }
        }

        return $hasError ? self::FAILURE : self::SUCCESS;
    }
}
