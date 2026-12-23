<?php

namespace App\Filament\Resources\BackupLogs\Pages;

use App\Filament\Resources\BackupLogs\BackupLogResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBackupLog extends EditRecord
{
    protected static string $resource = BackupLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
