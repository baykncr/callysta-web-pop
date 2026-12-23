<?php

namespace Tests\Feature;

use App\Filament\Pages\ExportPelanggan;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Models\User;
use App\Services\Export\CustomerExcelExporter;
use App\Services\Export\CustomerExportColumns;
use App\Services\Export\CustomerExportQueryService;
use App\Services\Export\CustomerWhatsappFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ExportPelangganTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kelurahan $ktg;

    private Kelurahan $pmj;

    private Router $routerKtg;

    private Router $routerPmj;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);

        $this->ktg = Kelurahan::factory()->create(['code' => 'KTG', 'name' => 'Karangtengah']);
        $this->pmj = Kelurahan::factory()->create(['code' => 'PMJ', 'name' => 'Pamijen']);

        $this->routerKtg = Router::factory()->create([
            'name' => 'POP Karangtengah',
            'area_code' => 'KTG',
            'default_kelurahan_id' => $this->ktg->id,
        ]);

        $this->routerPmj = Router::factory()->create([
            'name' => 'POP Pamijen',
            'area_code' => 'PMJ',
            'default_kelurahan_id' => $this->pmj->id,
        ]);

        // Older sync in November 2026
        $novBatch = SyncBatch::factory()->create([
            'router_id' => $this->routerKtg->id,
            'period_month' => '2026-11',
            'status' => 'success',
        ]);
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Lama11KTG',
            'final_name' => 'Pelanggan Lama',
            'final_rt' => '01',
            'final_rw' => '01',
            'is_online' => true,
            'is_standard_format' => true,
        ]);

        // Two syncs in December 2026 for KTG (only the newest batch should be exported)
        $decOldBatch = SyncBatch::factory()->create([
            'router_id' => $this->routerKtg->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decOldBatch->id,
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'DuplikatLama',
            'final_name' => 'Duplikat Lama',
            'final_rt' => '02',
            'final_rw' => '04',
        ]);

        $decLatestKtg = SyncBatch::factory()->create([
            'router_id' => $this->routerKtg->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);

        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decLatestKtg->id,
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Bayu24KTG',
            'final_name' => 'Bayu',
            'final_rt' => '02',
            'final_rw' => '04',
            'profile' => '20Mbps',
            'remote_address' => '10.10.1.11',
            'caller_id' => 'AA:BB:CC:DD:EE:11',
            'is_online' => true,
            'is_standard_format' => true,
        ]);

        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decLatestKtg->id,
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Agus34KTG',
            'final_name' => 'Agus',
            'final_rt' => '03',
            'final_rw' => '04',
            'profile' => '15Mbps',
            'remote_address' => '10.10.1.12',
            'caller_id' => 'AA:BB:CC:DD:EE:12',
            'is_online' => false,
            'is_standard_format' => true,
        ]);

        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decLatestKtg->id,
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Budi54KTG',
            'final_name' => 'Budi',
            'final_rt' => '05',
            'final_rw' => '04',
            'profile' => '30Mbps',
            'is_online' => true,
            'is_standard_format' => true,
        ]);

        // December 2026 for PMJ
        $decLatestPmj = SyncBatch::factory()->create([
            'router_id' => $this->routerPmj->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);

        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decLatestPmj->id,
            'router_id' => $this->routerPmj->id,
            'kelurahan_id' => $this->pmj->id,
            'pppoe_username' => 'SukhediPMJ',
            'final_name' => 'Sukhedi',
            'final_rt' => null,
            'final_rw' => null,
            'is_online' => true,
            'is_standard_format' => false,
            'suggested_username' => null,
        ]);
    }

    public function test_cascading_filters_period_pop_kelurahan_and_multi_rt_rw_work_accurately(): void
    {
        $service = app(CustomerExportQueryService::class);

        $this->assertArrayHasKey('2026-12', $service->periodOptions());
        $this->assertArrayHasKey('2026-11', $service->periodOptions());
        $this->assertSame('2026-12', $service->latestPeriod());

        // Period 2026-11 only has router KTG
        $novRouters = $service->routerOptions('2026-11');
        $this->assertArrayHasKey($this->routerKtg->id, $novRouters);
        $this->assertArrayNotHasKey($this->routerPmj->id, $novRouters);

        // Period 2026-12 -> POP KTG -> Kelurahan KTG -> RT/RW options
        $rtRwOptions = $service->rtRwOptions('2026-12', $this->routerKtg->id, $this->ktg->id);
        $this->assertArrayHasKey('02/04', $rtRwOptions);
        $this->assertArrayHasKey('03/04', $rtRwOptions);
        $this->assertArrayHasKey('05/04', $rtRwOptions);

        // Multi RT/RW select: 02/04 and 03/04 only (excludes 05/04 and older Dec batch)
        $records = $service->getRecords([
            'period_month' => '2026-12',
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'rt_rw_list' => ['02/04', '03/04'],
        ]);

        $this->assertCount(2, $records);
        $this->assertSame(['Bayu', 'Agus'], $records->pluck('final_name')->all());

        // Filter online only inside the same multi RT/RW
        $onlineOnly = $service->getRecords([
            'period_month' => '2026-12',
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'rt_rw_list' => ['02/04', '03/04'],
            'online_status' => 'online',
        ]);

        $this->assertCount(1, $onlineOnly);
        $this->assertSame('Bayu', $onlineOnly->first()->final_name);
    }

    public function test_excel_exporter_creates_valid_xlsx_with_dynamic_columns(): void
    {
        $queryService = app(CustomerExportQueryService::class);
        $exporter = app(CustomerExcelExporter::class);

        $filters = [
            'period_month' => '2026-12',
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'rt_rw_list' => ['02/04', '03/04'],
        ];

        $records = $queryService->getRecords($filters);
        $result = $exporter->generateFile(
            $records,
            CustomerExportColumns::columnsForPreset(CustomerExportColumns::PRESET_PENARIK_UANG),
            $filters,
            CustomerExportColumns::PRESET_PENARIK_UANG,
            true,
        );

        $this->assertFileExists($result['path']);
        $this->assertStringEndsWith('.xlsx', $result['filename']);

        $reader = new Reader;
        $reader->open($result['path']);

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($result['path']);

        $this->assertSame('PT. CALLYSTA TOTAL SOLUSINDO — DATA PELANGGAN POP', $rows[0][0]);
        $this->assertSame(['No', 'Nama Pelanggan'], $rows[2]);
        $this->assertSame([1, 'Bayu'], $rows[3]);
        $this->assertSame([2, 'Agus'], $rows[4]);
    }

    public function test_whatsapp_formatter_renders_penarik_uang_and_teknis_presets(): void
    {
        $queryService = app(CustomerExportQueryService::class);
        $formatter = app(CustomerWhatsappFormatter::class);

        $filters = [
            'period_month' => '2026-12',
            'router_id' => $this->routerKtg->id,
            'kelurahan_id' => $this->ktg->id,
            'rt_rw_list' => ['02/04', '03/04'],
        ];

        $records = $queryService->getRecords($filters);

        $waPenarik = $formatter->format(
            $records,
            CustomerExportColumns::columnsForPreset(CustomerExportColumns::PRESET_PENARIK_UANG),
            $filters,
            true,
            true,
        );

        $this->assertStringContainsString('*DATA PELANGGAN — PT. CALLYSTA TOTAL SOLUSINDO*', $waPenarik);
        $this->assertStringContainsString('*Karangtengah — RT 02 / RW 04* (1)', $waPenarik);
        $this->assertStringContainsString('1. Bayu', $waPenarik);
        $this->assertStringContainsString('*Karangtengah — RT 03 / RW 04* (1)', $waPenarik);
        $this->assertStringContainsString('1. Agus', $waPenarik);
        $this->assertStringNotContainsString('10.10.1.11', $waPenarik);

        $waTeknis = $formatter->format(
            $records,
            CustomerExportColumns::columnsForPreset(CustomerExportColumns::PRESET_TEKNIS),
            $filters,
            false,
            false,
        );

        $this->assertStringContainsString('*Bayu*', $waTeknis);
        $this->assertStringContainsString('Bayu24KTG', $waTeknis);
        $this->assertStringContainsString('10.10.1.11', $waTeknis);
        $this->assertStringContainsString('AA:BB:CC:DD:EE:11', $waTeknis);
    }

    public function test_export_pelanggan_filament_page_switches_presets_and_downloads_xlsx(): void
    {
        Livewire::test(ExportPelanggan::class)
            ->assertOk()
            ->assertSee('Export Data Pelanggan (Excel & WhatsApp)')
            ->assertSet('data.preset', CustomerExportColumns::PRESET_PENARIK_UANG)
            ->assertSet('data.columns', ['final_name'])
            ->set('data.preset', CustomerExportColumns::PRESET_REKAP_ADMIN)
            ->assertSet('data.columns', CustomerExportColumns::columnsForPreset(CustomerExportColumns::PRESET_REKAP_ADMIN))
            ->set('data.router_id', $this->routerKtg->id)
            ->set('data.kelurahan_id', $this->ktg->id)
            ->set('data.rt_rw_list', ['02/04'])
            ->assertSee('1 pelanggan cocok')
            ->assertSee('Bayu')
            ->call('downloadExcel')
            ->assertFileDownloaded();
    }
}
