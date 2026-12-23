<?php

namespace App\Filament\Widgets;

use App\Models\CustomerOverride;
use App\Models\CustomerSnapshot;
use App\Models\Router;
use App\Models\SyncBatch;
use Filament\Widgets\Widget;

class PopNamingProgressWidget extends Widget
{
    protected string $view = 'filament.widgets.pop-naming-progress-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    /**
     * Gather latest standardization progress per active POP router.
     *
     * @return array{items: array<int, array<string, mixed>>, overallRate: float, overallStandard: int, overallTotal: int}
     */
    public function getProgressData(): array
    {
        $routers = Router::query()
            ->where('is_active', true)
            ->where('router_type', Router::TYPE_POP_PPPOE)
            ->orderBy('area_code')
            ->get();

        $latestBatchIds = SyncBatch::latestSuccessfulBatchIds();
        $latestBatchesByRouter = $latestBatchIds === []
            ? collect()
            : SyncBatch::query()
                ->whereIn('id', $latestBatchIds)
                ->get()
                ->keyBy('router_id');

        $overriddenCounts = $latestBatchIds === []
            ? collect()
            : CustomerSnapshot::query()
                ->whereIn('sync_batch_id', $latestBatchIds)
                ->where('is_standard_format', false)
                ->where('is_overridden', true)
                ->selectRaw('router_id, COUNT(*) as aggregate')
                ->groupBy('router_id')
                ->pluck('aggregate', 'router_id');

        $migratedCounts = CustomerOverride::query()
            ->whereNotNull('migrated_at')
            ->selectRaw('router_id, COUNT(*) as aggregate')
            ->groupBy('router_id')
            ->pluck('aggregate', 'router_id');

        $items = [];
        $overallStandard = 0;
        $overallTotal = 0;

        foreach ($routers as $router) {
            /** @var ?SyncBatch $batch */
            $batch = $latestBatchesByRouter->get($router->id);

            $total = $batch?->total_secrets ?? 0;
            $standard = $batch?->total_standard ?? 0;
            $nonStandard = $batch?->total_non_standard ?? 0;
            $active = $batch?->total_active ?? 0;
            $rate = $batch?->standardComplianceRate() ?? 0.0;

            $overallStandard += $standard;
            $overallTotal += $total;

            $barColor = match (true) {
                $total === 0 => '#94a3b8',
                $rate >= 85.0 => '#10b981',
                $rate >= 50.0 => '#f59e0b',
                default => '#ef4444',
            };

            $items[] = [
                'router_id' => $router->id,
                'area_code' => $router->area_code,
                'name' => $router->name,
                'has_synced' => $batch !== null,
                'period_month' => $batch?->period_month,
                'last_synced_human' => $batch?->finished_at?->diffForHumans() ?? 'Belum pernah sync',
                'total' => $total,
                'active' => $active,
                'standard' => $standard,
                'non_standard' => $nonStandard,
                'overridden_non_standard' => (int) ($overriddenCounts[$router->id] ?? 0),
                'migrated_count' => (int) ($migratedCounts[$router->id] ?? 0),
                'rate' => $rate,
                'bar_color' => $barColor,
            ];
        }

        $overallRate = $overallTotal > 0
            ? round(($overallStandard / $overallTotal) * 100, 1)
            : 0.0;

        return [
            'items' => $items,
            'overallRate' => $overallRate,
            'overallStandard' => $overallStandard,
            'overallTotal' => $overallTotal,
        ];
    }
}
