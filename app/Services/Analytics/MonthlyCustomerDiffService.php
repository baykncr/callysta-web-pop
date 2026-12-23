<?php

namespace App\Services\Analytics;

use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class MonthlyCustomerDiffService
{
    /**
     * Return available YYYY-MM periods ordered newest first.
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
                // Keep raw YYYY-MM.
            }
            $options[$period] = $label;
        }

        return $options;
    }

    /**
     * Suggest default [previousPeriod, currentPeriod] pair from available sync batches.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function defaultPeriodPair(): array
    {
        $periods = array_keys($this->periodOptions());

        if ($periods === []) {
            return [null, null];
        }

        if (count($periods) === 1) {
            return [$periods[0], $periods[0]];
        }

        return [$periods[1], $periods[0]];
    }

    /**
     * Compare two sync periods (baseline vs target) with optional POP & Kelurahan filters.
     * Automatically distinguishes genuine New/Churned customers from MAC-matched username renames.
     *
     * @return array{
     *     from_period: ?string,
     *     to_period: ?string,
     *     total_from: int,
     *     total_to: int,
     *     net_change: int,
     *     new_customers: list<array<string, mixed>>,
     *     lost_customers: list<array<string, mixed>>,
     *     disabled_customers: list<array<string, mixed>>,
     *     renamed_customers: list<array<string, mixed>>,
     *     same_period: bool
     * }
     */
    public function compare(
        ?string $fromPeriod,
        ?string $toPeriod,
        ?int $routerId = null,
        ?int $kelurahanId = null,
    ): array {
        if (blank($fromPeriod) || blank($toPeriod)) {
            return [
                'from_period' => $fromPeriod,
                'to_period' => $toPeriod,
                'total_from' => 0,
                'total_to' => 0,
                'net_change' => 0,
                'new_customers' => [],
                'lost_customers' => [],
                'disabled_customers' => [],
                'renamed_customers' => [],
                'same_period' => false,
            ];
        }

        $fromSnapshots = $this->loadPeriodSnapshots($fromPeriod, $routerId, $kelurahanId);
        $toSnapshots = $this->loadPeriodSnapshots($toPeriod, $routerId, $kelurahanId);

        $fromByKey = [];
        foreach ($fromSnapshots as $snap) {
            $fromByKey[$this->compositeKey($snap)] = $snap;
        }

        $toByKey = [];
        foreach ($toSnapshots as $snap) {
            $toByKey[$this->compositeKey($snap)] = $snap;
        }

        $rawAdded = [];
        foreach ($toByKey as $key => $snap) {
            if (! isset($fromByKey[$key])) {
                $rawAdded[$key] = $snap;
            }
        }

        $rawRemoved = [];
        foreach ($fromByKey as $key => $snap) {
            if (! isset($toByKey[$key])) {
                $rawRemoved[$key] = $snap;
            }
        }

        // Detect username renames by matching identical (router_id + caller_id MAC) across removed & added!
        $removedByRouterMac = [];
        foreach ($rawRemoved as $key => $snap) {
            $mac = strtoupper(trim((string) ($snap->caller_id ?? '')));
            if ($mac !== '') {
                $removedByRouterMac["{$snap->router_id}|{$mac}"] = $key;
            }
        }

        $renamedCustomers = [];
        $matchedRemovedKeys = [];
        $matchedAddedKeys = [];

        foreach ($rawAdded as $addedKey => $addedSnap) {
            $mac = strtoupper(trim((string) ($addedSnap->caller_id ?? '')));
            if ($mac === '') {
                continue;
            }

            $macLookup = "{$addedSnap->router_id}|{$mac}";
            if (! isset($removedByRouterMac[$macLookup])) {
                continue;
            }

            $removedKey = $removedByRouterMac[$macLookup];
            if (isset($matchedRemovedKeys[$removedKey])) {
                continue;
            }

            $removedSnap = $rawRemoved[$removedKey];
            $matchedRemovedKeys[$removedKey] = true;
            $matchedAddedKeys[$addedKey] = true;

            $renamedCustomers[] = [
                'router_code' => $addedSnap->router?->area_code ?? '-',
                'old_username' => $removedSnap->pppoe_username,
                'new_username' => $addedSnap->pppoe_username,
                'final_name' => $addedSnap->final_name ?: $addedSnap->pppoe_username,
                'rt_rw' => $addedSnap->rtRwLabel() ?? '-',
                'kelurahan' => $addedSnap->kelurahan?->name ?? '-',
                'caller_id' => $mac,
                'profile' => $addedSnap->profile ?? '-',
            ];
        }

        $newCustomers = [];
        foreach ($rawAdded as $addedKey => $snap) {
            if (isset($matchedAddedKeys[$addedKey])) {
                continue;
            }
            $newCustomers[] = $this->mapSnapshotRow($snap);
        }

        $lostCustomers = [];
        foreach ($rawRemoved as $removedKey => $snap) {
            if (isset($matchedRemovedKeys[$removedKey])) {
                continue;
            }
            $lostCustomers[] = $this->mapSnapshotRow($snap);
        }

        // Disabled / Isolir customers in target period (marked whether newly disabled vs already disabled)
        $disabledCustomers = [];
        foreach ($toByKey as $key => $snap) {
            if (! $snap->is_disabled) {
                continue;
            }

            $wasDisabled = isset($fromByKey[$key]) ? $fromByKey[$key]->is_disabled : false;
            $row = $this->mapSnapshotRow($snap);
            $row['newly_disabled'] = ! $wasDisabled;
            $disabledCustomers[] = $row;
        }

        usort($disabledCustomers, static fn (array $a, array $b): int => ($b['newly_disabled'] <=> $a['newly_disabled']) ?: strcmp($a['final_name'], $b['final_name']));

        return [
            'from_period' => $fromPeriod,
            'to_period' => $toPeriod,
            'total_from' => $fromSnapshots->count(),
            'total_to' => $toSnapshots->count(),
            'net_change' => count($newCustomers) - count($lostCustomers),
            'new_customers' => $newCustomers,
            'lost_customers' => $lostCustomers,
            'disabled_customers' => $disabledCustomers,
            'renamed_customers' => $renamedCustomers,
            'same_period' => $fromPeriod === $toPeriod,
        ];
    }

    /**
     * Format the monthly change report for WhatsApp copy-paste.
     *
     * @param  array<string, mixed>  $diff
     */
    public function formatWhatsappReport(array $diff, ?int $routerId = null, ?int $kelurahanId = null): string
    {
        $popLabel = $routerId !== null
            ? (Router::query()->whereKey($routerId)->value('area_code') ?? 'POP')
            : 'Semua POP';
        $kelLabel = $kelurahanId !== null
            ? (Kelurahan::query()->whereKey($kelurahanId)->value('name') ?? 'Lokasi')
            : 'Semua Lokasi';

        $net = (int) ($diff['net_change'] ?? 0);
        $netSigned = $net > 0 ? "+{$net}" : (string) $net;

        $lines = [
            '*LAPORAN PERUBAHAN PELANGGAN — PT. CALLYSTA TOTAL SOLUSINDO*',
            "Perbandingan: {$diff['from_period']} → {$diff['to_period']}",
            "POP: {$popLabel} | Lokasi: {$kelLabel}",
            "Total: {$diff['total_from']} → {$diff['total_to']} (Selisih Bersih: {$netSigned})",
            '',
            '*1. PASANG BARU ('.count($diff['new_customers']).')*',
        ];

        if ($diff['new_customers'] === []) {
            $lines[] = '_Tidak ada pasang baru._';
        } else {
            foreach ($diff['new_customers'] as $i => $row) {
                $lines[] = ($i + 1).". *{$row['final_name']}* ({$row['pppoe_username']}) | {$row['rt_rw']} | {$row['kelurahan']} | {$row['profile']}";
            }
        }

        $lines[] = '';
        $lines[] = '*2. HILANG / BERHENTI ('.count($diff['lost_customers']).')*';

        if ($diff['lost_customers'] === []) {
            $lines[] = '_Tidak ada pelanggan hilang._';
        } else {
            foreach ($diff['lost_customers'] as $i => $row) {
                $lines[] = ($i + 1).". *{$row['final_name']}* ({$row['pppoe_username']}) | {$row['rt_rw']} | {$row['kelurahan']} | {$row['profile']}";
            }
        }

        $lines[] = '';
        $lines[] = '*3. ISOLIR / DISABLED ('.count($diff['disabled_customers']).')*';

        if ($diff['disabled_customers'] === []) {
            $lines[] = '_Tidak ada pelanggan disabled._';
        } else {
            foreach ($diff['disabled_customers'] as $i => $row) {
                $tag = $row['newly_disabled'] ? '[BARU]' : '[LAMA]';
                $lines[] = ($i + 1).". {$tag} *{$row['final_name']}* ({$row['pppoe_username']}) | {$row['kelurahan']}";
            }
        }

        if ($diff['renamed_customers'] !== []) {
            $lines[] = '';
            $lines[] = '*4. RENAME / MIGRASI USERNAME VIA MAC ('.count($diff['renamed_customers']).')*';
            foreach ($diff['renamed_customers'] as $i => $row) {
                $lines[] = ($i + 1).". {$row['old_username']} → *{$row['new_username']}* ({$row['final_name']})";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Format compact HTML summary for Telegram Bot delivery.
     *
     * @param  array<string, mixed>  $diff
     */
    public function formatTelegramReport(array $diff, ?int $routerId = null, ?int $kelurahanId = null): string
    {
        $popLabel = $routerId !== null
            ? (Router::query()->whereKey($routerId)->value('area_code') ?? 'POP')
            : 'Semua POP';
        $kelLabel = $kelurahanId !== null
            ? (Kelurahan::query()->whereKey($kelurahanId)->value('name') ?? 'Lokasi')
            : 'Semua Lokasi';

        $net = (int) ($diff['net_change'] ?? 0);
        $netSigned = $net > 0 ? "+{$net}" : (string) $net;

        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $lines = [
            '<b>[LAPORAN PERUBAHAN BULANAN] Callysta POP</b>',
            'Periode: <b>'.$e((string) $diff['from_period']).' → '.$e((string) $diff['to_period']).'</b>',
            'POP: <b>'.$e((string) $popLabel).'</b> · Lokasi: <b>'.$e((string) $kelLabel).'</b>',
            "Total: {$diff['total_from']} → <b>{$diff['total_to']}</b> (Net: <b>{$netSigned}</b>)",
            '',
            'Pasang Baru: <b>'.count($diff['new_customers']).'</b>',
            'Hilang / Berhenti: <b>'.count($diff['lost_customers']).'</b>',
            'Isolir / Disabled: <b>'.count($diff['disabled_customers']).'</b>',
            'Rename via MAC: <b>'.count($diff['renamed_customers']).'</b>',
        ];

        if ($diff['new_customers'] !== []) {
            $lines[] = '';
            $lines[] = '<b>Daftar Pasang Baru (maks 10):</b>';
            foreach (array_slice($diff['new_customers'], 0, 10) as $i => $row) {
                $lines[] = ($i + 1).'. '.$e($row['final_name']).' (<code>'.$e($row['pppoe_username']).'</code>) — '.$e($row['kelurahan']);
            }
        }

        if ($diff['lost_customers'] !== []) {
            $lines[] = '';
            $lines[] = '<b>Daftar Hilang / Berhenti (maks 10):</b>';
            foreach (array_slice($diff['lost_customers'], 0, 10) as $i => $row) {
                $lines[] = ($i + 1).'. '.$e($row['final_name']).' (<code>'.$e($row['pppoe_username']).'</code>) — '.$e($row['kelurahan']);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Load snapshots from the latest successful SyncBatch per router in the given period.
     *
     * @return Collection<int, CustomerSnapshot>
     */
    private function loadPeriodSnapshots(string $periodMonth, ?int $routerId, ?int $kelurahanId): Collection
    {
        $batchQuery = SyncBatch::query()
            ->where('status', 'success')
            ->where('period_month', $periodMonth);

        if ($routerId !== null) {
            $batchQuery->where('router_id', $routerId);
        }

        $batchIds = $batchQuery
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('router_id')
            ->pluck('max_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($batchIds === []) {
            return collect();
        }

        $query = CustomerSnapshot::query()
            ->with(['router', 'kelurahan'])
            ->whereIn('sync_batch_id', $batchIds)
            ->orderBy('router_id')
            ->orderBy('final_name');

        if ($kelurahanId !== null) {
            $query->where('kelurahan_id', $kelurahanId);
        }

        return $query->get();
    }

    private function compositeKey(CustomerSnapshot $snap): string
    {
        return "{$snap->router_id}|{$snap->pppoe_username}";
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSnapshotRow(CustomerSnapshot $snap): array
    {
        return [
            'router_code' => $snap->router?->area_code ?? '-',
            'pppoe_username' => $snap->pppoe_username,
            'final_name' => $snap->final_name ?: $snap->pppoe_username,
            'rt_rw' => $snap->rtRwLabel() ?? '-',
            'kelurahan' => $snap->kelurahan?->name ?? '-',
            'profile' => $snap->profile ?? '-',
            'remote_address' => $snap->remote_address ?? '-',
            'caller_id' => $snap->caller_id ?? '-',
            'is_online' => $snap->is_online,
            'is_disabled' => $snap->is_disabled,
        ];
    }
}
