<?php

namespace App\Filament\Resources\CustomerSnapshots\Pages;

use App\Filament\Resources\CustomerSnapshots\CustomerSnapshotResource;
use App\Filament\Widgets\PopNamingProgressWidget;
use App\Models\CustomerSnapshot;
use App\Models\SyncBatch;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCustomerSnapshots extends ListRecords
{
    protected static string $resource = CustomerSnapshotResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            PopNamingProgressWidget::class,
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $latestBatchIds = SyncBatch::latestSuccessfulBatchIds();

        $baseCountQuery = fn (): Builder => $latestBatchIds === []
            ? CustomerSnapshot::query()->whereRaw('1 = 0')
            : CustomerSnapshot::query()->whereIn('sync_batch_id', $latestBatchIds);

        $totalAll = $baseCountQuery()->count();
        $totalAudit = $baseCountQuery()->where('is_standard_format', false)->count();
        $totalStandard = $baseCountQuery()->where('is_standard_format', true)->count();
        $totalOverridden = $baseCountQuery()->where('is_overridden', true)->count();

        return [
            'all' => Tab::make('Semua Pelanggan')
                ->badge($totalAll)
                ->badgeColor('gray'),
            'audit' => Tab::make('Audit Penamaan / Belum Standar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_standard_format', false))
                ->badge($totalAudit)
                ->badgeColor($totalAudit > 0 ? 'warning' : 'success'),
            'standard' => Tab::make('Standar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_standard_format', true))
                ->badge($totalStandard)
                ->badgeColor('success'),
            'overridden' => Tab::make('Sudah Di-Override')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_overridden', true))
                ->badge($totalOverridden)
                ->badgeColor('info'),
        ];
    }
}
