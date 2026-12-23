<?php

namespace App\Filament\Resources\BackupLogs\Pages;

use App\Filament\Resources\BackupLogs\BackupLogResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBackupLog extends CreateRecord
{
    protected static string $resource = BackupLogResource::class;
}
