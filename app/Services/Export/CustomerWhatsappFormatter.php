<?php

namespace App\Services\Export;

use App\Models\CustomerSnapshot;
use Illuminate\Support\Collection;

class CustomerWhatsappFormatter
{
    public function __construct(
        private readonly CustomerExportQueryService $queryService,
    ) {}

    /**
     * Format filtered CustomerSnapshot records into clean WhatsApp-ready text.
     *
     * @param  Collection<int, CustomerSnapshot>  $records
     * @param  array<int, string>  $selectedColumns
     * @param  array<string, mixed>  $filters
     */
    public function format(
        Collection $records,
        array $selectedColumns,
        array $filters,
        bool $groupByRtRw = true,
        bool $includeHeader = true,
    ): string {
        $columns = CustomerExportColumns::sanitizeColumns($selectedColumns);
        $meta = $this->queryService->describeFilters($filters);

        $lines = [];

        if ($includeHeader) {
            $lines[] = '*DATA PELANGGAN — PT. CALLYSTA TOTAL SOLUSINDO*';
            $lines[] = "Periode: {$meta['period']} | POP: {$meta['pop']}";
            $lines[] = "Kelurahan: {$meta['kelurahan']} | RT/RW: {$meta['rt_rw']}";
            $lines[] = "Total: {$records->count()} pelanggan";
            $lines[] = '';
        }

        if ($records->isEmpty()) {
            $lines[] = '_Tidak ada data pelanggan yang cocok dengan filter ini._';

            return implode("\n", $lines);
        }

        if ($groupByRtRw) {
            $grouped = $records->groupBy(static function (CustomerSnapshot $snapshot): string {
                $kelurahanName = $snapshot->kelurahan?->name ?? 'Tanpa Kelurahan';
                $rtRw = $snapshot->rtRwLabel() ?? 'Belum Ada RT/RW';

                return "{$kelurahanName} — {$rtRw}";
            });

            foreach ($grouped as $groupLabel => $groupItems) {
                $lines[] = "*{$groupLabel}* ({$groupItems->count()})";
                $index = 1;
                foreach ($groupItems as $snapshot) {
                    $lines[] = $this->formatRecordLine($index++, $snapshot, $columns);
                }
                $lines[] = '';
            }

            return rtrim(implode("\n", $lines));
        }

        $index = 1;
        foreach ($records as $snapshot) {
            $lines[] = $this->formatRecordLine($index++, $snapshot, $columns);
        }

        return implode("\n", $lines);
    }

    /**
     * Format a single numbered WhatsApp row based on the chosen dynamic columns.
     *
     * @param  list<string>  $columns
     */
    private function formatRecordLine(int $number, CustomerSnapshot $snapshot, array $columns): string
    {
        if (count($columns) === 1) {
            $value = CustomerExportColumns::extractValue($snapshot, $columns[0]);

            return "{$number}. {$value}";
        }

        $parts = [];
        foreach ($columns as $position => $columnKey) {
            $value = CustomerExportColumns::extractValue($snapshot, $columnKey);
            $parts[] = $position === 0 ? "*{$value}*" : $value;
        }

        return "{$number}. ".implode(' | ', $parts);
    }
}
