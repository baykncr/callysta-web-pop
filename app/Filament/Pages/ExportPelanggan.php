<?php

namespace App\Filament\Pages;

use App\Services\Export\CustomerExcelExporter;
use App\Services\Export\CustomerExportColumns;
use App\Services\Export\CustomerExportQueryService;
use App\Services\Export\CustomerWhatsappFormatter;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

class ExportPelanggan extends Page
{
    protected string $view = 'filament.pages.export-pelanggan';

    protected static string|BackedEnum|null $navigationIcon = 'callysta-export';

    protected static string|UnitEnum|null $navigationGroup = 'Operasional POP';

    protected static ?string $navigationLabel = 'Export Excel & WA';

    protected static ?string $title = 'Export Data Pelanggan (Excel & WhatsApp)';

    protected static ?int $navigationSort = 4;

    /**
     * Reactive form state.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(CustomerExportQueryService $queryService): void
    {
        $this->form->fill([
            'period_month' => $queryService->latestPeriod(),
            'router_id' => null,
            'kelurahan_id' => null,
            'rt_rw_list' => [],
            'online_status' => 'all',
            'format_status' => 'all',
            'preset' => CustomerExportColumns::PRESET_PENARIK_UANG,
            'columns' => CustomerExportColumns::columnsForPreset(CustomerExportColumns::PRESET_PENARIK_UANG),
            'include_number' => true,
            'group_by_rt_rw' => true,
            'include_wa_header' => true,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Filter Bertingkat (Periode → POP → Kelurahan → Multi RT/RW)')
                    ->icon('callysta-map-area')
                    ->iconColor('primary')
                    ->description('Pilih periode terlebih dahulu; pilihan POP, Kelurahan, dan daftar RT/RW akan menyesuaikan secara otomatis.')
                    ->columns(2)
                    ->schema([
                        Select::make('period_month')
                            ->label('1. Periode Sync (YYYY-MM)')
                            ->placeholder('Pilih Periode (Terbaru)')
                            ->options(fn (CustomerExportQueryService $queryService): array => $queryService->periodOptions())
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('router_id', null);
                                $set('kelurahan_id', null);
                                $set('rt_rw_list', []);
                            }),
                        Select::make('router_id')
                            ->label('2. POP / Router')
                            ->placeholder('Semua POP')
                            ->options(fn (Get $get, CustomerExportQueryService $queryService): array => $queryService->routerOptions(
                                is_string($get('period_month')) ? $get('period_month') : null,
                            ))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('kelurahan_id', null);
                                $set('rt_rw_list', []);
                            }),
                        Select::make('kelurahan_id')
                            ->label('3. Kelurahan')
                            ->placeholder('Semua Kelurahan')
                            ->options(fn (Get $get, CustomerExportQueryService $queryService): array => $queryService->kelurahanOptions(
                                is_string($get('period_month')) ? $get('period_month') : null,
                                filled($get('router_id')) ? (int) $get('router_id') : null,
                            ))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('rt_rw_list', []);
                            }),
                        Select::make('rt_rw_list')
                            ->label('4. Multi RT / RW')
                            ->placeholder('Semua RT/RW (bisa pilih lebih dari satu)')
                            ->multiple()
                            ->searchable()
                            ->options(fn (Get $get, CustomerExportQueryService $queryService): array => $queryService->rtRwOptions(
                                is_string($get('period_month')) ? $get('period_month') : null,
                                filled($get('router_id')) ? (int) $get('router_id') : null,
                                filled($get('kelurahan_id')) ? (int) $get('kelurahan_id') : null,
                            ))
                            ->live(),
                        Select::make('online_status')
                            ->label('Status Koneksi')
                            ->options([
                                'all' => 'Semua (Online & Offline)',
                                'online' => 'Hanya Online',
                                'offline' => 'Hanya Offline',
                            ])
                            ->default('all')
                            ->live(),
                        Select::make('format_status')
                            ->label('Status Format Penamaan')
                            ->options([
                                'all' => 'Semua Pelanggan',
                                'standard' => 'Hanya Format Standar',
                                'non_standard' => 'Hanya Belum Standar',
                            ])
                            ->default('all')
                            ->live(),
                    ]),

                Section::make('Preset & Kolom Dinamis')
                    ->icon('callysta-export')
                    ->iconColor('info')
                    ->description('Pilih 1 dari 3 preset cepat lalu centang/hapus kolom sesuai kebutuhan.')
                    ->schema([
                        ToggleButtons::make('preset')
                            ->label('Preset Cepat')
                            ->options([
                                CustomerExportColumns::PRESET_PENARIK_UANG => 'Penarik Uang (Cuma Nama)',
                                CustomerExportColumns::PRESET_REKAP_ADMIN => 'Rekap Admin',
                                CustomerExportColumns::PRESET_TEKNIS => 'Teknis / NOC',
                            ])
                            ->colors([
                                CustomerExportColumns::PRESET_PENARIK_UANG => 'success',
                                CustomerExportColumns::PRESET_REKAP_ADMIN => 'primary',
                                CustomerExportColumns::PRESET_TEKNIS => 'info',
                            ])
                            ->inline()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (filled($state)) {
                                    $set('columns', CustomerExportColumns::columnsForPreset($state));
                                }
                            }),
                        CheckboxList::make('columns')
                            ->label('Pilih Kolom Output (Excel & WhatsApp)')
                            ->options(CustomerExportColumns::options())
                            ->columns(3)
                            ->bulkToggleable()
                            ->required()
                            ->live(),
                        Toggle::make('include_number')
                            ->label('Nomor Urut (Excel)')
                            ->default(true)
                            ->inline(false)
                            ->live(),
                        Toggle::make('group_by_rt_rw')
                            ->label('Kelompokkan per RT/RW (WhatsApp)')
                            ->default(true)
                            ->inline(false)
                            ->live(),
                        Toggle::make('include_wa_header')
                            ->label('Header Ringkasan (WhatsApp)')
                            ->default(true)
                            ->inline(false)
                            ->live(),
                    ]),
            ]);
    }

    /**
     * Download filtered customers as a styled .xlsx Excel workbook.
     */
    public function downloadExcel(
        CustomerExportQueryService $queryService,
        CustomerExcelExporter $exporter,
    ): ?BinaryFileResponse {
        $filters = $this->currentFilters();
        $records = $queryService->getRecords($filters);

        if ($records->isEmpty()) {
            Notification::make()
                ->title('Tidak ada data untuk di-export')
                ->body('Sesuaikan filter Periode, POP, Kelurahan, atau RT/RW terlebih dahulu.')
                ->warning()
                ->send();

            return null;
        }

        $columns = $this->selectedColumns();
        $preset = (string) ($this->data['preset'] ?? CustomerExportColumns::PRESET_PENARIK_UANG);
        $includeNumber = (bool) ($this->data['include_number'] ?? true);

        $file = $exporter->generateFile($records, $columns, $filters, $preset, $includeNumber);

        return response()
            ->download($file['path'], $file['filename'], [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Build live preview data (record count, sample table rows, and WhatsApp formatted text).
     *
     * @return array{
     *     total: int,
     *     headers: list<string>,
     *     rows: list<list<string>>,
     *     whatsappText: string,
     *     includeNumber: bool
     * }
     */
    public function getPreviewData(): array
    {
        $queryService = app(CustomerExportQueryService::class);
        $waFormatter = app(CustomerWhatsappFormatter::class);

        $filters = $this->currentFilters();
        $columns = $this->selectedColumns();
        $columnLabels = CustomerExportColumns::options();
        $includeNumber = (bool) ($this->data['include_number'] ?? true);
        $groupByRtRw = (bool) ($this->data['group_by_rt_rw'] ?? true);
        $includeWaHeader = (bool) ($this->data['include_wa_header'] ?? true);

        $records = $queryService->getRecords($filters);

        $headers = [];
        foreach ($columns as $key) {
            $headers[] = $columnLabels[$key] ?? $key;
        }

        $rows = [];
        foreach ($records->take(20) as $snapshot) {
            $row = [];
            foreach ($columns as $key) {
                $row[] = CustomerExportColumns::extractValue($snapshot, $key);
            }
            $rows[] = $row;
        }

        $whatsappText = $waFormatter->format(
            $records,
            $columns,
            $filters,
            $groupByRtRw,
            $includeWaHeader,
        );

        return [
            'total' => $records->count(),
            'headers' => $headers,
            'rows' => $rows,
            'whatsappText' => $whatsappText,
            'includeNumber' => $includeNumber,
        ];
    }

    /**
     * Notify user after copying WhatsApp text via browser clipboard.
     */
    public function notifyCopied(): void
    {
        Notification::make()
            ->title('Teks WhatsApp berhasil disalin!')
            ->body('Silakan langsung tempel (Ctrl+V) di chat atau grup WhatsApp.')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function currentFilters(): array
    {
        return [
            'period_month' => $this->data['period_month'] ?? null,
            'router_id' => $this->data['router_id'] ?? null,
            'kelurahan_id' => $this->data['kelurahan_id'] ?? null,
            'rt_rw_list' => $this->data['rt_rw_list'] ?? [],
            'online_status' => $this->data['online_status'] ?? 'all',
            'format_status' => $this->data['format_status'] ?? 'all',
        ];
    }

    /**
     * @return list<string>
     */
    private function selectedColumns(): array
    {
        $raw = $this->data['columns'] ?? [];

        return CustomerExportColumns::sanitizeColumns(is_array($raw) ? $raw : []);
    }
}
