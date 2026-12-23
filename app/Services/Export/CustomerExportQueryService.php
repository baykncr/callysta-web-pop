<?php

namespace App\Services\Export;

use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerExportQueryService
{
    public const RT_RW_UNSET = '__UNSET__';

    /**
     * Level 1 options: Available YYYY-MM periods from successful sync batches.
     *
     * @return array<string, string>
     */
    public function periodOptions(): array
    {
        $periods = SyncBatch::query()
            ->where('status', 'success')
            ->select('period_month')
            ->distinct()
            ->orderByDesc('period_month')
            ->pluck('period_month')
            ->all();

        $options = [];
        foreach ($periods as $period) {
            $label = $period;
            try {
                $label = Carbon::createFromFormat('Y-m', $period)->translatedFormat('F Y')." ({$period})";
            } catch (\Throwable) {
                // Keep raw YYYY-MM if format is unexpected.
            }
            $options[$period] = $label;
        }

        return $options;
    }

    /**
     * Return the newest available period_month or null if no sync has ever succeeded.
     */
    public function latestPeriod(): ?string
    {
        $period = SyncBatch::query()
            ->where('status', 'success')
            ->orderByDesc('period_month')
            ->value('period_month');

        return is_string($period) ? $period : null;
    }

    /**
     * Level 2 options: POP / Routers available for the chosen period.
     *
     * @return array<int, string>
     */
    public function routerOptions(?string $periodMonth): array
    {
        $batchIds = SyncBatch::latestSuccessfulBatchIds($periodMonth);
        if ($batchIds === []) {
            return [];
        }

        $routerIds = SyncBatch::query()
            ->whereIn('id', $batchIds)
            ->pluck('router_id')
            ->unique()
            ->all();

        return Router::query()
            ->whereIn('id', $routerIds)
            ->orderBy('area_code')
            ->get()
            ->mapWithKeys(static fn (Router $router): array => [
                $router->id => "{$router->area_code} — {$router->name}",
            ])
            ->all();
    }

    /**
     * Level 3 options: Kelurahans present in the selected Period -> POP scope (with counts).
     *
     * @return array<int, string>
     */
    public function kelurahanOptions(?string $periodMonth, ?int $routerId): array
    {
        $batchIds = $this->scopedBatchIds($periodMonth, $routerId);
        if ($batchIds === []) {
            return [];
        }

        $counts = CustomerSnapshot::query()
            ->whereIn('sync_batch_id', $batchIds)
            ->whereNotNull('kelurahan_id')
            ->selectRaw('kelurahan_id, COUNT(*) as aggregate')
            ->groupBy('kelurahan_id')
            ->pluck('aggregate', 'kelurahan_id');

        if ($counts->isEmpty()) {
            return [];
        }

        return Kelurahan::query()
            ->whereIn('id', $counts->keys()->all())
            ->orderBy('code')
            ->get()
            ->mapWithKeys(static fn (Kelurahan $kelurahan): array => [
                $kelurahan->id => "{$kelurahan->code} — {$kelurahan->name} ({$counts[$kelurahan->id]})",
            ])
            ->all();
    }

    /**
     * Level 4 options: Multi-select RT/RW pairs present in the selected Period -> POP -> Kelurahan scope.
     *
     * @return array<string, string>
     */
    public function rtRwOptions(?string $periodMonth, ?int $routerId, ?int $kelurahanId): array
    {
        $batchIds = $this->scopedBatchIds($periodMonth, $routerId);
        if ($batchIds === []) {
            return [];
        }

        $query = CustomerSnapshot::query()
            ->whereIn('sync_batch_id', $batchIds);

        if ($kelurahanId !== null) {
            $query->where('kelurahan_id', $kelurahanId);
        }

        $rows = $query
            ->selectRaw('final_rt, final_rw, COUNT(*) as aggregate')
            ->groupBy('final_rt', 'final_rw')
            ->orderByRaw('CASE WHEN final_rt IS NULL THEN 1 ELSE 0 END, final_rt ASC, final_rw ASC')
            ->get();

        $options = [];
        foreach ($rows as $row) {
            $rt = $row->final_rt;
            $rw = $row->final_rw;
            $count = (int) $row->aggregate;

            if (blank($rt) && blank($rw)) {
                $options[self::RT_RW_UNSET] = "Belum Ada RT/RW ({$count})";

                continue;
            }

            $key = ($rt ?? '').'/'.($rw ?? '');
            $options[$key] = sprintf('RT %s / RW %s (%d)', $rt ?? '-', $rw ?? '-', $count);
        }

        return $options;
    }

    /**
     * Build the filtered CustomerSnapshot query for preview, Excel export, and WhatsApp formatting.
     *
     * @param  array{
     *     period_month?: ?string,
     *     router_id?: int|string|null,
     *     kelurahan_id?: int|string|null,
     *     rt_rw_list?: array<int, string>,
     *     online_status?: ?string,
     *     format_status?: ?string
     * }  $filters
     * @return Builder<CustomerSnapshot>
     */
    public function query(array $filters): Builder
    {
        $periodMonth = isset($filters['period_month']) && filled($filters['period_month'])
            ? (string) $filters['period_month']
            : null;
        $routerId = isset($filters['router_id']) && filled($filters['router_id'])
            ? (int) $filters['router_id']
            : null;
        $kelurahanId = isset($filters['kelurahan_id']) && filled($filters['kelurahan_id'])
            ? (int) $filters['kelurahan_id']
            : null;
        $rtRwList = is_array($filters['rt_rw_list'] ?? null)
            ? array_values(array_filter($filters['rt_rw_list'], static fn (mixed $v): bool => is_string($v) && $v !== ''))
            : [];
        $onlineStatus = (string) ($filters['online_status'] ?? 'all');
        $formatStatus = (string) ($filters['format_status'] ?? 'all');

        $batchIds = $this->scopedBatchIds($periodMonth, $routerId);

        $query = CustomerSnapshot::query()
            ->with(['router', 'kelurahan', 'customerOverride']);

        if ($batchIds === []) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('sync_batch_id', $batchIds);

        if ($kelurahanId !== null) {
            $query->where('kelurahan_id', $kelurahanId);
        }

        if ($rtRwList !== []) {
            $query->where(function (Builder $sub) use ($rtRwList): void {
                foreach ($rtRwList as $pair) {
                    if ($pair === self::RT_RW_UNSET) {
                        $sub->orWhere(function (Builder $unset): void {
                            $unset->whereNull('final_rt')->whereNull('final_rw');
                        });

                        continue;
                    }

                    [$rt, $rw] = array_pad(explode('/', $pair, 2), 2, '');
                    $sub->orWhere(function (Builder $pairQuery) use ($rt, $rw): void {
                        if ($rt === '') {
                            $pairQuery->whereNull('final_rt');
                        } else {
                            $pairQuery->where('final_rt', $rt);
                        }

                        if ($rw === '') {
                            $pairQuery->whereNull('final_rw');
                        } else {
                            $pairQuery->where('final_rw', $rw);
                        }
                    });
                }
            });
        }

        if ($onlineStatus === 'online') {
            $query->where('is_online', true);
        } elseif ($onlineStatus === 'offline') {
            $query->where('is_online', false);
        }

        if ($formatStatus === 'standard') {
            $query->where('is_standard_format', true);
        } elseif ($formatStatus === 'non_standard') {
            $query->where('is_standard_format', false);
        }

        return $query
            ->orderBy('router_id')
            ->orderByRaw('CASE WHEN kelurahan_id IS NULL THEN 1 ELSE 0 END, kelurahan_id ASC')
            ->orderByRaw('CASE WHEN final_rt IS NULL THEN 1 ELSE 0 END, final_rt ASC, final_rw ASC')
            ->orderBy('final_name');
    }

    /**
     * Execute the filtered query and return CustomerSnapshot collection.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CustomerSnapshot>
     */
    public function getRecords(array $filters): Collection
    {
        return $this->query($filters)->get();
    }

    /**
     * Build a human-readable filter summary for Excel header & WhatsApp intro.
     *
     * @param  array<string, mixed>  $filters
     * @return array{period: string, pop: string, kelurahan: string, rt_rw: string}
     */
    public function describeFilters(array $filters): array
    {
        $period = filled($filters['period_month'] ?? null)
            ? (string) $filters['period_month']
            : ($this->latestPeriod() ?? 'Terbaru');

        $router = filled($filters['router_id'] ?? null)
            ? Router::query()->find((int) $filters['router_id'])
            : null;
        $pop = $router ? "{$router->area_code} ({$router->name})" : 'Semua POP';

        $kelurahanModel = filled($filters['kelurahan_id'] ?? null)
            ? Kelurahan::query()->find((int) $filters['kelurahan_id'])
            : null;
        $kelurahan = $kelurahanModel ? "{$kelurahanModel->code} — {$kelurahanModel->name}" : 'Semua Kelurahan';

        $rtRwList = is_array($filters['rt_rw_list'] ?? null) ? $filters['rt_rw_list'] : [];
        if ($rtRwList === []) {
            $rtRw = 'Semua RT/RW';
        } else {
            $labels = array_map(static function (string $pair): string {
                if ($pair === self::RT_RW_UNSET) {
                    return 'Belum Ada RT/RW';
                }
                [$rt, $rw] = array_pad(explode('/', $pair, 2), 2, '-');

                return "RT {$rt}/RW {$rw}";
            }, $rtRwList);
            $rtRw = implode(', ', $labels);
        }

        return [
            'period' => $period,
            'pop' => $pop,
            'kelurahan' => $kelurahan,
            'rt_rw' => $rtRw,
        ];
    }

    /**
     * Resolve latest successful batch IDs scoped to optional period and router.
     *
     * @return array<int, int>
     */
    private function scopedBatchIds(?string $periodMonth, ?int $routerId): array
    {
        $query = SyncBatch::query()->where('status', 'success');

        if (filled($periodMonth)) {
            $query->where('period_month', $periodMonth);
        }

        if ($routerId !== null) {
            $query->where('router_id', $routerId);
        }

        return $query
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('router_id')
            ->pluck('max_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }
}
