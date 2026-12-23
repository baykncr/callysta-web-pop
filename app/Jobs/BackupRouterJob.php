<?php

namespace App\Jobs;

use App\Models\BackupLog;
use App\Services\Backup\RouterBackupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class BackupRouterJob implements ShouldQueue
{
    use Queueable;

    /**
     * Number of attempts before marking the job failed.
     */
    public int $tries = 2;

    /**
     * Maximum seconds the job may run.
     */
    public int $timeout = 180;

    public function __construct(
        public readonly int $backupLogId,
    ) {}

    /**
     * Execute the queued backup job.
     */
    public function handle(RouterBackupService $backupService): void
    {
        $log = BackupLog::query()->find($this->backupLogId);
        if ($log === null) {
            return;
        }

        $backupService->executeBackupLog($log);
    }
}
