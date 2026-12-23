<?php

namespace App\Services\Export;

use App\Models\CustomerSnapshot;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class CustomerExcelExporter
{
    public function __construct(
        private readonly CustomerExportQueryService $queryService,
    ) {}

    /**
     * Generate a styled .xlsx file on disk and return its temporary path and suggested download filename.
     *
     * @param  Collection<int, CustomerSnapshot>  $records
     * @param  array<int, string>  $selectedColumns
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string}
     */
    public function generateFile(
        Collection $records,
        array $selectedColumns,
        array $filters,
        string $preset = CustomerExportColumns::PRESET_PENARIK_UANG,
        bool $includeNumber = true,
    ): array {
        $columns = CustomerExportColumns::sanitizeColumns($selectedColumns);
        $columnLabels = CustomerExportColumns::options();
        $meta = $this->queryService->describeFilters($filters);

        $tempDir = storage_path('app/private/exports');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $periodSlug = preg_replace('/[^A-Za-z0-9\-]/', '', $meta['period']) ?: 'terbaru';
        $presetSlug = preg_replace('/[^A-Za-z0-9_\-]/', '', $preset) ?: 'custom';
        $timestamp = now()->format('Ymd-His');
        $filename = "callysta-pelanggan-{$periodSlug}-{$presetSlug}-{$timestamp}.xlsx";
        $filePath = $tempDir.DIRECTORY_SEPARATOR.uniqid('export_', true).'.xlsx';

        $options = new Options;
        $colIndex = 1;
        if ($includeNumber) {
            $options->setColumnWidth(7.0, $colIndex++);
        }
        foreach ($columns as $columnKey) {
            $options->setColumnWidth(CustomerExportColumns::excelWidth($columnKey), $colIndex++);
        }

        $writer = new Writer($options);
        $writer->setCreator('PT. Callysta Total Solusindo');
        $writer->openToFile($filePath);

        $titleStyle = (new Style)
            ->setFontBold()
            ->setFontSize(13)
            ->setFontColor('0C4A6E');

        $metaStyle = (new Style)
            ->setFontSize(10)
            ->setFontColor('475569');

        $headerStyle = (new Style)
            ->setFontBold()
            ->setFontSize(11)
            ->setFontColor(Color::WHITE)
            ->setBackgroundColor('0284C7');

        $writer->addRow(Row::fromValues(['PT. CALLYSTA TOTAL SOLUSINDO — DATA PELANGGAN POP'], $titleStyle));
        $writer->addRow(Row::fromValues([
            "Periode: {$meta['period']} | POP: {$meta['pop']} | Kelurahan: {$meta['kelurahan']} | RT/RW: {$meta['rt_rw']} | Total: {$records->count()} pelanggan",
        ], $metaStyle));
        $writer->addRow(Row::fromValues([]));

        $headers = [];
        if ($includeNumber) {
            $headers[] = 'No';
        }
        foreach ($columns as $columnKey) {
            $headers[] = $columnLabels[$columnKey] ?? $columnKey;
        }
        $writer->addRow(Row::fromValues($headers, $headerStyle));

        $rowNumber = 1;
        foreach ($records as $snapshot) {
            $values = [];
            if ($includeNumber) {
                $values[] = $rowNumber++;
            }
            foreach ($columns as $columnKey) {
                $values[] = CustomerExportColumns::extractValue($snapshot, $columnKey);
            }
            $writer->addRow(Row::fromValues($values));
        }

        $writer->close();

        return [
            'path' => $filePath,
            'filename' => $filename,
        ];
    }
}
