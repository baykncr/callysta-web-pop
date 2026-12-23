<?php

namespace App\Filament\Resources\CustomerOverrides;

use App\Filament\Resources\CustomerOverrides\Pages\CreateCustomerOverride;
use App\Filament\Resources\CustomerOverrides\Pages\EditCustomerOverride;
use App\Filament\Resources\CustomerOverrides\Pages\ListCustomerOverrides;
use App\Filament\Resources\CustomerOverrides\Schemas\CustomerOverrideForm;
use App\Filament\Resources\CustomerOverrides\Tables\CustomerOverridesTable;
use App\Models\CustomerOverride;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CustomerOverrideResource extends Resource
{
    protected static ?string $model = CustomerOverride::class;

    protected static string|BackedEnum|null $navigationIcon = 'callysta-override';

    protected static string|UnitEnum|null $navigationGroup = 'Operasional POP';

    protected static ?string $navigationLabel = 'Override & Migrasi';

    protected static ?string $modelLabel = 'Override Pelanggan';

    protected static ?string $pluralModelLabel = 'Override Lokal & Tracking Migrasi';

    protected static ?string $recordTitleAttribute = 'pppoe_username';

    protected static ?int $navigationSort = 2;

    /**
     * @return Builder<CustomerOverride>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['router', 'kelurahan', 'updatedBy']);
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerOverrideForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomerOverridesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomerOverrides::route('/'),
            'create' => CreateCustomerOverride::route('/create'),
            'edit' => EditCustomerOverride::route('/{record}/edit'),
        ];
    }
}
