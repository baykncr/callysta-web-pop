<?php

namespace App\Filament\Resources\Routers\Pages;

use App\Filament\Resources\Routers\RouterResource;
use App\Models\Router;
use App\Services\Backup\RouterBackupService;
use App\Services\Mikrotik\MikrotikSyncService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ListRouters extends ListRecords
{
    protected static string $resource = RouterResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Router')
                ->badge(fn (): int => Router::query()->count()),
            'pop' => Tab::make('POP PPPoE')
                ->badge(fn (): int => Router::query()->where('router_type', Router::TYPE_POP_PPPOE)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('router_type', Router::TYPE_POP_PPPOE)),
            'corporate' => Tab::make('Korporat')
                ->badge(fn (): int => Router::query()->where('router_type', Router::TYPE_CORPORATE_BACKUP)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('router_type', Router::TYPE_CORPORATE_BACKUP)),
            'school' => Tab::make('Sekolah')
                ->badge(fn (): int => Router::query()->where('router_type', Router::TYPE_SCHOOL_BACKUP)->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('router_type', Router::TYPE_SCHOOL_BACKUP)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync_all_active')
                ->label('Sync Semua POP Aktif')
                ->icon('callysta-sync')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Sync Semua Router POP PPPoE Aktif?')
                ->modalDescription('Sistem akan menarik /rest/ppp/secret & /rest/ppp/active dari semua router POP PPPoE aktif (router Korporat & Sekolah dilewati otomatis).')
                ->modalSubmitActionLabel('Jalankan Sync')
                ->action(function (MikrotikSyncService $syncService): void {
                    $routers = Router::query()
                        ->where('is_active', true)
                        ->where('router_type', Router::TYPE_POP_PPPOE)
                        ->orderBy('area_code')
                        ->get();

                    if ($routers->isEmpty()) {
                        Notification::make()
                            ->title('Belum ada Router POP PPPoE aktif')
                            ->warning()
                            ->send();

                        return;
                    }

                    $succeeded = 0;
                    $failed = [];
                    $totalSecrets = 0;
                    $totalMigrated = 0;

                    foreach ($routers as $router) {
                        try {
                            $result = $syncService->syncRouter($router, Auth::id(), 'manual');
                            $succeeded++;
                            $totalSecrets += $result->batch->total_secrets;
                            $totalMigrated += $result->migratedOverridesCount;
                        } catch (Throwable $exception) {
                            $failed[] = "{$router->area_code}: {$exception->getMessage()}";
                        }
                    }

                    if ($failed === []) {
                        $migrationNote = $totalMigrated > 0 ? " · {$totalMigrated} migrasi MAC terdeteksi" : '';

                        Notification::make()
                            ->title("Sync {$succeeded} POP Berhasil")
                            ->body("Total {$totalSecrets} pelanggan PPPoE berhasil disinkronkan{$migrationNote}.")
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
                }),
            Action::make('backup_all_active')
                ->label('Backup Semua Router')
                ->icon('callysta-backup-cloud')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Antrekan Backup .rsc Semua Router Aktif?')
                ->modalDescription('Semua router aktif (POP, Korporat & Sekolah dengan Auto-Backup ON + SSH terisi) akan dimasukkan ke Laravel Queue untuk backup lokal & Google Drive.')
                ->modalSubmitActionLabel('Antrekan Backup')
                ->action(function (RouterBackupService $backupService): void {
                    $routers = Router::query()
                        ->where('is_active', true)
                        ->where('auto_backup_enabled', true)
                        ->orderBy('area_code')
                        ->get();

                    $queued = 0;
                    foreach ($routers as $router) {
                        if (! $router->hasSshCredentials()) {
                            continue;
                        }
                        $backupService->dispatchQueuedBackup($router, Auth::id(), 'manual');
                        $queued++;
                    }

                    if ($queued === 0) {
                        Notification::make()
                            ->title('Belum ada router dengan kredensial SSH siap backup')
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title("{$queued} job backup .rsc dimasukkan ke Queue")
                        ->body('Pantau statusnya di menu Backup & Log → Log Backup (.rsc).')
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
