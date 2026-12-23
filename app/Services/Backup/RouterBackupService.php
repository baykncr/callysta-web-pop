<?php

namespace App\Services\Backup;

use App\Filament\Resources\BackupLogs\BackupLogResource;
use App\Jobs\BackupRouterJob;
use App\Models\BackupLog;
use App\Models\Router;
use App\Models\User;
use App\Services\Notifications\TelegramNotifierService;
use Filament\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class RouterBackupService
{
    public function __construct(
        private readonly MikrotikSshClient $sshClient,
        private readonly GoogleDriveClient $googleDriveClient,
        private readonly LocalMirrorBackupService $mirrorService,
        private readonly TelegramNotifierService $telegramNotifier,
    ) {}

    /**
     * Create a queued BackupLog entry and dispatch it onto Laravel Queue.
     */
    public function dispatchQueuedBackup(
        Router $router,
        ?int $triggeredBy = null,
        string $triggerType = 'manual',
    ): BackupLog {
        $now = now();
        $subFolder = $router->backupSubFolderPath($now);
        $fileName = $router->backupFileName($now);

        $log = BackupLog::query()->create([
            'router_id' => $router->id,
            'triggered_by' => $triggeredBy,
            'trigger_type' => $triggerType,
            'status' => 'queued',
            'file_name' => $fileName,
            'gdrive_folder_path' => $this->resolveTargetFolderLabel($subFolder),
        ]);

        BackupRouterJob::dispatch($log->id);

        return $log;
    }

    /**
     * Create a BackupLog entry and execute it immediately in-process (bypassing queue worker).
     */
    public function runBackupNow(
        Router $router,
        ?int $triggeredBy = null,
        string $triggerType = 'manual',
    ): BackupLog {
        $now = now();
        $subFolder = $router->backupSubFolderPath($now);
        $fileName = $router->backupFileName($now);

        $log = BackupLog::query()->create([
            'router_id' => $router->id,
            'triggered_by' => $triggeredBy,
            'trigger_type' => $triggerType,
            'status' => 'queued',
            'file_name' => $fileName,
            'gdrive_folder_path' => $this->resolveTargetFolderLabel($subFolder),
        ]);

        return $this->executeBackupLog($log);
    }

    /**
     * Execute an existing BackupLog: stream /export show-sensitive via SSH, save locally,
     * and mirror to Google Drive Desktop folder and/or upload via Google Drive OAuth 2.0.
     */
    public function executeBackupLog(BackupLog $log): BackupLog
    {
        $router = $log->router()->firstOrFail();
        $startedAt = now();
        $startMicro = microtime(true);

        $subFolder = $router->backupSubFolderPath($startedAt);
        $fileName = $router->backupFileName($startedAt);
        $localRoot = trim((string) config('backup_pop.local_root', 'backups'), '/');
        $relativePath = "{$localRoot}/{$subFolder}/{$fileName}";

        $log->forceFill([
            'status' => 'running',
            'file_name' => $fileName,
            'gdrive_folder_path' => $this->resolveTargetFolderLabel($subFolder),
            'started_at' => $startedAt,
            'error_message' => null,
        ])->save();

        try {
            $rscContent = $this->sshClient->exportSensitive($router);

            Storage::disk('local')->put($relativePath, $rscContent);
            $fullPath = Storage::disk('local')->path($relativePath);
            $fileSize = strlen($rscContent);
            $sha256 = hash('sha256', $rscContent);

            $log->forceFill([
                'status' => 'local_saved',
                'local_path' => $relativePath,
                'file_size_bytes' => $fileSize,
                'sha256_hash' => $sha256,
            ])->save();

            $router->forceFill([
                'last_backed_up_at' => now(),
            ])->save();

            // Mode 1: Direct mirror to Google Drive for Desktop / custom local folder (e.g. G:\My Drive\Backup-MikroTik).
            if ($this->mirrorService->isEnabled()) {
                try {
                    $mirrored = $this->mirrorService->copyRscToMirror($rscContent, $subFolder, $fileName);

                    $log->forceFill([
                        'status' => 'uploaded',
                        'gdrive_folder_path' => $mirrored['folder_path'],
                        'gdrive_uploaded_at' => now(),
                    ])->save();
                } catch (Throwable $mirrorException) {
                    $log->forceFill([
                        'status' => 'local_saved',
                        'error_message' => 'Backup lokal berhasil, tetapi salin ke folder Google Drive Desktop gagal: '.$mirrorException->getMessage(),
                    ])->save();
                }
            }

            // Mode 2: Google Drive OAuth 2.0 API upload (optional, e.g. headless VPS).
            if ($this->googleDriveClient->isConnected()) {
                $gdriveFolderPath = $this->googleDriveClient->rootFolderName().'/'.$subFolder;

                try {
                    $uploaded = $this->googleDriveClient->uploadRscFile($fullPath, $fileName, $gdriveFolderPath);

                    $log->forceFill([
                        'status' => 'uploaded',
                        'gdrive_folder_path' => $uploaded['folder_path'],
                        'gdrive_file_id' => $uploaded['file_id'],
                        'gdrive_web_url' => $uploaded['web_url'],
                        'gdrive_uploaded_at' => now(),
                        'error_message' => null,
                    ])->save();
                } catch (Throwable $driveException) {
                    if ($log->status !== 'uploaded') {
                        $log->forceFill([
                            'status' => 'local_saved',
                            'error_message' => 'Backup lokal berhasil, tetapi upload Google Drive OAuth gagal: '.$driveException->getMessage(),
                        ])->save();
                    }
                }
            }

            $log->forceFill([
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startMicro) * 1000),
            ])->save();

            $freshLog = $log->fresh(['router']);
            $this->telegramNotifier->notifyBackupCompleted($freshLog);
            $this->sendWebBackupNotification($freshLog, true);

            return $freshLog;
        } catch (Throwable $exception) {
            $log->forceFill([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $startMicro) * 1000),
            ])->save();

            $failedLog = $log->fresh(['router']);
            $this->telegramNotifier->notifyBackupFailed($failedLog);
            $this->sendWebBackupNotification($failedLog, false);

            throw $exception;
        }
    }

    /**
     * Retry syncing an already saved local .rsc BackupLog to Google Drive Desktop folder or OAuth 2.0.
     */
    public function uploadExistingLogToGoogleDrive(BackupLog $log): BackupLog
    {
        if (blank($log->local_path) || ! Storage::disk('local')->exists($log->local_path)) {
            throw new RuntimeException('File backup lokal tidak tersedia untuk disalin / di-upload ulang.');
        }

        $router = $log->router()->first();
        $fullPath = Storage::disk('local')->path($log->local_path);
        $fileName = $log->file_name ?: basename($log->local_path);
        $timestamp = $log->created_at ?? now();
        $subFolder = $router !== null
            ? $router->backupSubFolderPath($timestamp)
            : $timestamp->format('Y-m');

        if ($this->mirrorService->isEnabled()) {
            $content = (string) Storage::disk('local')->get($log->local_path);
            $mirrored = $this->mirrorService->copyRscToMirror($content, $subFolder, $fileName);

            $log->forceFill([
                'status' => 'uploaded',
                'gdrive_folder_path' => $mirrored['folder_path'],
                'gdrive_uploaded_at' => now(),
                'error_message' => null,
            ])->save();

            return $log->fresh();
        }

        if (! $this->googleDriveClient->isConnected()) {
            throw new RuntimeException('Atur Folder Google Drive Desktop (misal G:\\My Drive\\Backup-MikroTik) atau hubungkan Google Drive OAuth terlebih dahulu.');
        }

        $folderPath = $this->googleDriveClient->rootFolderName().'/'.$subFolder;
        $uploaded = $this->googleDriveClient->uploadRscFile($fullPath, $fileName, $folderPath);

        $log->forceFill([
            'status' => 'uploaded',
            'gdrive_folder_path' => $uploaded['folder_path'],
            'gdrive_file_id' => $uploaded['file_id'],
            'gdrive_web_url' => $uploaded['web_url'],
            'gdrive_uploaded_at' => now(),
            'error_message' => null,
        ])->save();

        return $log->fresh();
    }

    private function resolveTargetFolderLabel(string $subFolder): string
    {
        if ($this->mirrorService->isEnabled()) {
            $normalizedSub = trim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subFolder), DIRECTORY_SEPARATOR);

            return $this->mirrorService->getMirrorPath().DIRECTORY_SEPARATOR.$normalizedSub;
        }

        return $this->googleDriveClient->rootFolderName().'/'.$subFolder;
    }

    /**
     * Push a Filament database notification (bell icon in topbar) for backup success/failure.
     */
    private function sendWebBackupNotification(BackupLog $log, bool $succeeded): void
    {
        try {
            $recipients = User::query()->get();
            if ($recipients->isEmpty()) {
                return;
            }

            $router = $log->router;
            $label = $router ? "{$router->area_code} ({$router->name})" : 'Router';

            if ($succeeded) {
                $statusNote = $log->status === 'uploaded'
                    ? "Tersimpan di {$log->gdrive_folder_path}"
                    : 'Tersimpan di backup lokal Laravel';

                Notification::make()
                    ->title("Backup .rsc Berhasil — {$label}")
                    ->body("File {$log->file_name} ({$log->formattedFileSize()}) · {$statusNote}")
                    ->icon('callysta-backup-cloud')
                    ->success()
                    ->actions([
                        NotificationAction::make('open_logs')
                            ->label('Lihat Log Backup')
                            ->url(BackupLogResource::getUrl('index')),
                    ])
                    ->sendToDatabase($recipients);

                return;
            }

            Notification::make()
                ->title("SSH / Backup Gagal — {$label}")
                ->body(mb_substr((string) ($log->error_message ?: 'Koneksi SSH atau proses backup gagal.'), 0, 260))
                ->icon('callysta-ssh-terminal')
                ->danger()
                ->actions([
                    NotificationAction::make('open_logs')
                        ->label('Cek Log Backup')
                        ->url(BackupLogResource::getUrl('index')),
                ])
                ->sendToDatabase($recipients);
        } catch (Throwable) {
            // Never let web notification errors interrupt backup execution.
        }
    }
}
