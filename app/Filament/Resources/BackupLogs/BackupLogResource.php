<?php

namespace App\Filament\Resources\BackupLogs;

use App\Filament\Resources\BackupLogs\Pages\ListBackupLogs;
use App\Filament\Resources\BackupLogs\Schemas\BackupLogForm;
use App\Filament\Resources\BackupLogs\Tables\BackupLogsTable;
use App\Models\BackupLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BackupLogResource extends Resource
{
    protected static ?string $model = BackupLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'callysta-backup-cloud';

    protected static string|UnitEnum|null $navigationGroup = 'Backup & Log';

    protected static ?string $navigationLabel = 'Log Backup (.rsc)';

    protected static ?string $modelLabel = 'Log Backup';

    protected static ?string $pluralModelLabel = 'Log Backup MikroTik (.rsc)';

    protected static ?string $recordTitleAttribute = 'file_name';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<BackupLog>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['router', 'triggeredBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return BackupLogForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BackupLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBackupLogs::route('/'),
        ];
    }
}
