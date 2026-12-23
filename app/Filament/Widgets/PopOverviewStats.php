<?php

namespace App\Filament\Widgets;

use App\Models\BackupLog;
use App\Models\CustomerSnapshot;
use App\Models\Router;
use App\Models\SyncBatch;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PopOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $activePopRouters = Router::query()
            ->where('is_active', true)
            ->where('router_type', Router::TYPE_POP_PPPOE)
            ->count();
        $activeCorporateRouters = Router::query()
            ->where('is_active', true)
            ->where('router_type', Router::TYPE_CORPORATE_BACKUP)
            ->count();
        $activeSchoolRouters = Router::query()
            ->where('is_active', true)
            ->where('router_type', Router::TYPE_SCHOOL_BACKUP)
            ->count();
        $activeRouters = $activePopRouters + $activeCorporateRouters + $activeSchoolRouters;

        $latestBatchIds = SyncBatch::latestSuccessfulBatchIds();
        $totalCustomers = 0;
        $onlineCustomers = 0;
        $nonStandardCustomers = 0;

        if ($latestBatchIds !== []) {
            $totalCustomers = CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->count();
            $onlineCustomers = CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->where('is_online', true)
                ->count();
            $nonStandardCustomers = CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->where('is_standard_format', false)
                ->count();
        }

        $todayBackups = BackupLog::query()
            ->whereDate('created_at', today())
            ->whereIn('status', ['local_saved', 'uploaded'])
            ->count();

        return [
            Stat::make('Router Aktif', (string) $activeRouters)
                ->description("{$activePopRouters} POP · {$activeCorporateRouters} Korporat · {$activeSchoolRouters} Sekolah")
                ->descriptionIcon('callysta-router')
                ->color('primary'),
            Stat::make('Pelanggan Online', number_format($onlineCustomers))
                ->description('Dari '.number_format($totalCustomers).' akun PPPoE terakhir')
                ->descriptionIcon('callysta-sync')
                ->color('success'),
            Stat::make('Audit Penamaan', number_format($nonStandardCustomers))
                ->description($nonStandardCustomers > 0 ? 'Username belum standar' : 'Semua username sudah standar')
                ->descriptionIcon('callysta-audit')
                ->color($nonStandardCustomers > 0 ? 'warning' : 'success'),
            Stat::make('Backup .rsc Hari Ini', (string) $todayBackups)
                ->description('Berhasil tersimpan lokal / GDrive')
                ->descriptionIcon('callysta-backup-cloud')
                ->color('info'),
        ];
    }
}
