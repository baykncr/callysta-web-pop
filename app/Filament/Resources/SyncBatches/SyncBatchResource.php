<?php

namespace App\Filament\Resources\SyncBatches;

use App\Filament\Resources\SyncBatches\Pages\ListSyncBatches;
use App\Filament\Resources\SyncBatches\Schemas\SyncBatchForm;
use App\Filament\Resources\SyncBatches\Tables\SyncBatchesTable;
use App\Models\SyncBatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SyncBatchResource extends Resource
{
    protected static ?string $model = SyncBatch::class;

    protected static string|BackedEnum|null $navigationIcon = 'callysta-history';

    protected static string|UnitEnum|null $navigationGroup = 'Operasional POP';

    protected static ?string $navigationLabel = 'Riwayat Sync';

    protected static ?string $modelLabel = 'Riwayat Sync';

    protected static ?string $pluralModelLabel = 'Riwayat Sinkronisasi POP';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<SyncBatch>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['router', 'triggeredBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return SyncBatchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SyncBatchesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSyncBatches::route('/'),
        ];
    }
}
