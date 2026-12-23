<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ExportPelanggan;
use App\Filament\Resources\BackupLogs\BackupLogResource;
use App\Filament\Resources\CustomerSnapshots\CustomerSnapshotResource;
use App\Filament\Resources\Routers\RouterResource;
use App\Models\CustomerSnapshot;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Services\Backup\GoogleDriveClient;
use App\Services\Backup\LocalMirrorBackupService;
use App\Services\Mikrotik\MikrotikSyncService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Throwable;

class CallystaHeroWidget extends Widget
{
    protected string $view = 'filament.widgets.callysta-hero-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    /**
     * Gather live status metadata for the hero banner.
     *
     * @return array<string, mixed>
     */
    public function getHeroData(): array
    {
        $lastSync = SyncBatch::query()
            ->where('status', 'success')
            ->latest('finished_at')
            ->first();

        $latestBatchIds = SyncBatch::latestSuccessfulBatchIds();
        $pendingAudit = $latestBatchIds === []
            ? 0
            : CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->where('is_standard_format', false)
                ->count();

        $gdriveConnected = app(LocalMirrorBackupService::class)->isEnabled()
            || app(GoogleDriveClient::class)->isConnected();

        return [
            'user_name' => Auth::user()?->name ?? 'Admin',
            'last_sync_label' => $lastSync?->finished_at?->diffForHumans() ?? 'Belum pernah sync',
            'schedule_time' => (string) config('backup_pop.schedule_time', '02:00'),
            'gdrive_connected' => $gdriveConnected,
            'pending_audit' => $pendingAudit,
            'audit_url' => CustomerSnapshotResource::getUrl('index'),
            'export_url' => ExportPelanggan::getUrl(),
            'backup_url' => BackupLogResource::getUrl('index'),
            'routers_url' => RouterResource::getUrl('index'),
        ];
    }

    /**
     * Trigger sync across all active POP routers directly from the Dashboard hero.
     */
    public function syncAllActiveRouters(): void
    {
        $routers = Router::query()
            ->where('is_active', true)
            ->orderBy('area_code')
            ->get();

        if ($routers->isEmpty()) {
            Notification::make()
                ->title('Belum ada Router POP aktif')
                ->body('Tambahkan router di menu Master Data → Router POP terlebih dahulu.')
                ->warning()
                ->send();

            return;
        }

        $syncService = app(MikrotikSyncService::class);
        $succeeded = 0;
        $failed = [];
        $totalSecrets = 0;

        foreach ($routers as $router) {
            try {
                $result = $syncService->syncRouter($router, Auth::id(), 'manual');
                $succeeded++;
                $totalSecrets += $result->batch->total_secrets;
            } catch (Throwable $exception) {
                $failed[] = "{$router->area_code}: {$exception->getMessage()}";
            }
        }

        if ($failed === []) {
            Notification::make()
                ->title("Sync {$succeeded} Router POP Berhasil")
                ->body("Total {$totalSecrets} akun PPPoE berhasil diperbarui.")
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title("Sync Selesai: {$succeeded} berhasil, ".count($failed).' gagal')
            ->body(implode("\n", $failed))
            ->warning()
            ->persistent()
            ->send();
    }
}
