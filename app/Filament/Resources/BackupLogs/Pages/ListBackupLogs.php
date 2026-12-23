<?php

namespace App\Filament\Resources\BackupLogs\Pages;

use App\Filament\Pages\BackupSettings;
use App\Filament\Resources\BackupLogs\BackupLogResource;
use App\Models\Router;
use App\Services\Backup\RouterBackupService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListBackupLogs extends ListRecords
{
    protected static string $resource = BackupLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('queue_all_backups')
                ->label('Backup Semua POP (Queue)')
                ->icon('callysta-backup-cloud')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Antrekan Backup .rsc Semua POP Aktif?')
                ->modalDescription('Setiap router aktif dengan Auto-Backup ON dan kredensial SSH terisi akan dimasukkan ke Laravel Queue untuk streaming /export show-sensitive lalu disimpan lokal & di-upload ke Google Drive.')
                ->modalSubmitActionLabel('Antrekan Backup')
                ->action(function (RouterBackupService $backupService): void {
                    $routers = Router::query()
                        ->where('is_active', true)
                        ->where('auto_backup_enabled', true)
                        ->orderBy('area_code')
                        ->get();

                    $queued = 0;
                    $skipped = 0;

                    foreach ($routers as $router) {
                        if (! $router->hasSshCredentials()) {
                            $skipped++;

                            continue;
                        }

                        $backupService->dispatchQueuedBackup($router, Auth::id(), 'manual');
                        $queued++;
                    }

                    if ($queued === 0) {
                        Notification::make()
                            ->title('Tidak ada Router POP yang siap di-backup')
                            ->body('Pastikan POP aktif, Auto-Backup ON, dan kredensial SSH sudah diisi.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $skipNote = $skipped > 0 ? " ({$skipped} POP dilewati karena SSH belum diisi)" : '';

                    Notification::make()
                        ->title("{$queued} job backup berhasil dimasukkan ke Queue")
                        ->body("Pastikan queue worker berjalan (php artisan queue:work){$skipNote}.")
                        ->success()
                        ->send();
                }),
            Action::make('gdrive_settings')
                ->label('Pengaturan Google Drive')
                ->icon('callysta-ssh-terminal')
                ->color('gray')
                ->url(fn (): string => BackupSettings::getUrl()),
        ];
    }
}
