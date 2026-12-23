<?php

namespace App\Filament\Resources\CustomerSnapshots;

use App\Filament\Resources\CustomerSnapshots\Pages\ListCustomerSnapshots;
use App\Filament\Resources\CustomerSnapshots\Schemas\CustomerSnapshotForm;
use App\Filament\Resources\CustomerSnapshots\Tables\CustomerSnapshotsTable;
use App\Models\CustomerSnapshot;
use App\Models\SyncBatch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

class CustomerSnapshotResource extends Resource
{
    protected static ?string $model = CustomerSnapshot::class;

    protected static string|BackedEnum|null $navigationIcon = 'callysta-audit';

    protected static string|UnitEnum|null $navigationGroup = 'Operasional POP';

    protected static ?string $navigationLabel = 'Pelanggan & Audit';

    protected static ?string $modelLabel = 'Pelanggan PPPoE';

    protected static ?string $pluralModelLabel = 'Data Pelanggan & Audit Penamaan';

    protected static ?string $recordTitleAttribute = 'pppoe_username';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $nonStandardCount = Cache::remember('callysta:audit_badge_count', 30, static function (): int {
            $latestBatchIds = SyncBatch::latestSuccessfulBatchIds();

            if ($latestBatchIds === []) {
                return 0;
            }

            return CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->where('is_standard_format', false)
                ->count();
        });

        return $nonStandardCount > 0 ? (string) $nonStandardCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Jumlah username PPPoE belum standar pada sync terakhir';
    }

    /**
     * @return Builder<CustomerSnapshot>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['router', 'kelurahan', 'syncBatch', 'customerOverride']);
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerSnapshotForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomerSnapshotsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerSnapshots::route('/'),
        ];
    }
}
