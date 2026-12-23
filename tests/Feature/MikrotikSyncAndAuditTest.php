<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerOverrides\Pages\ListCustomerOverrides;
use App\Filament\Resources\CustomerSnapshots\Pages\ListCustomerSnapshots;
use App\Filament\Resources\Routers\Pages\ListRouters;
use App\Filament\Resources\SyncBatches\Pages\ListSyncBatches;
use App\Filament\Widgets\PopNamingProgressWidget;
use App\Models\CustomerOverride;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Models\User;
use App\Services\Mikrotik\MikrotikRestClient;
use App\Services\Mikrotik\MikrotikSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class MikrotikSyncAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kelurahan $ktg;

    private Kelurahan $pmj;

    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);

        $this->ktg = Kelurahan::factory()->create([
            'code' => 'KTG',
            'name' => 'Karangtengah',
            'is_active' => true,
        ]);

        $this->pmj = Kelurahan::factory()->create([
            'code' => 'PMJ',
            'name' => 'Pamijen',
            'is_active' => true,
        ]);

        $this->router = Router::factory()->create([
            'name' => 'POP Karangtengah (RB5009)',
            'area_code' => 'KTG',
            'default_kelurahan_id' => $this->ktg->id,
            'host' => '103.10.20.30',
            'rest_port' => 1414,
            'rest_use_ssl' => true,
            'rest_verify_ssl' => false,
            'rest_username' => 'api_ro',
            'rest_password' => 'secret123',
            'is_active' => true,
        ]);
    }

    public function test_rest_client_tests_connection_successfully(): void
    {
        Http::fake([
            'https://103.10.20.30:1414/rest/system/identity' => Http::response(['name' => 'RB5009-KTG']),
            'https://103.10.20.30:1414/rest/system/resource' => Http::response([
                'version' => '7.16.1 (stable)',
                'board-name' => 'RB5009UG+S+',
                'uptime' => '15d4h12m',
            ]),
        ]);

        $info = app(MikrotikRestClient::class)->testConnection($this->router);

        $this->assertSame('RB5009-KTG', $info['identity']);
        $this->assertSame('7.16.1 (stable)', $info['version']);
        $this->assertSame('RB5009UG+S+', $info['board_name']);
    }

    public function test_rest_client_throws_clear_error_on_http_401(): void
    {
        Http::fake([
            'https://103.10.20.30:1414/rest/system/identity' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 401');

        app(MikrotikRestClient::class)->testConnection($this->router);
    }

    public function test_sync_parses_merges_active_sessions_applies_overrides_and_tracks_caller_id_migration(): void
    {
        $budiOverride = CustomerOverride::factory()->create([
            'router_id' => $this->router->id,
            'pppoe_username' => 'BudiSantoso',
            'caller_id' => 'AA:BB:CC:DD:EE:01',
            'display_name' => 'Budi Santoso',
            'rt' => '02',
            'rw' => '04',
            'kelurahan_id' => $this->ktg->id,
            'suggested_username' => 'BudiSantoso24KTG',
            'migrated_at' => null,
        ]);

        Http::fake([
            'https://103.10.20.30:1414/rest/ppp/secret' => Http::sequence()
                ->push([
                    ['.id' => '*1', 'name' => 'Bayu24KTG', 'service' => 'pppoe', 'profile' => '20Mbps', 'disabled' => 'false'],
                    ['.id' => '*2', 'name' => 'SukhediPMJ', 'service' => 'pppoe', 'profile' => '15Mbps', 'disabled' => 'false'],
                    ['.id' => '*3', 'name' => 'BudiSantoso', 'service' => 'pppoe', 'profile' => '30Mbps', 'disabled' => 'false'],
                    ['.id' => '*99', 'name' => 'vpn_admin', 'service' => 'l2tp', 'profile' => 'default', 'disabled' => 'false'],
                ])
                ->push([
                    ['.id' => '*1', 'name' => 'Bayu24KTG', 'service' => 'pppoe', 'profile' => '20Mbps', 'disabled' => 'false'],
                    ['.id' => '*2', 'name' => 'SukhediPMJ', 'service' => 'pppoe', 'profile' => '15Mbps', 'disabled' => 'false'],
                    ['.id' => '*3', 'name' => 'BudiSantoso24KTG', 'service' => 'pppoe', 'profile' => '30Mbps', 'disabled' => 'false'],
                ]),
            'https://103.10.20.30:1414/rest/ppp/active' => Http::sequence()
                ->push([
                    ['name' => 'Bayu24KTG', 'address' => '10.10.1.11', 'caller-id' => 'aa:bb:cc:dd:ee:11', 'uptime' => '2d3h'],
                    ['name' => 'SukhediPMJ', 'address' => '10.10.1.12', 'caller-id' => 'aa:bb:cc:dd:ee:12', 'uptime' => '5h20m'],
                    ['name' => 'BudiSantoso', 'address' => '10.10.1.13', 'caller-id' => 'AA:BB:CC:DD:EE:01', 'uptime' => '1d1h'],
                ])
                ->push([
                    ['name' => 'BudiSantoso24KTG', 'address' => '10.10.1.13', 'caller-id' => 'AA:BB:CC:DD:EE:01', 'uptime' => '10m'],
                ]),
        ]);

        $syncService = app(MikrotikSyncService::class);
        $firstResult = $syncService->syncRouter($this->router, $this->admin->id, 'manual', '2026-12');

        $this->assertSame('success', $firstResult->batch->status);
        $this->assertSame(3, $firstResult->batch->total_secrets);
        $this->assertSame(3, $firstResult->batch->total_active);
        $this->assertSame(1, $firstResult->batch->total_standard);
        $this->assertSame(2, $firstResult->batch->total_non_standard);
        $this->assertSame(0, $firstResult->migratedOverridesCount);

        $bayuSnap = CustomerSnapshot::query()->where('pppoe_username', 'Bayu24KTG')->firstOrFail();
        $this->assertTrue($bayuSnap->is_standard_format);
        $this->assertSame('Bayu', $bayuSnap->final_name);
        $this->assertSame('02', $bayuSnap->final_rt);
        $this->assertSame('04', $bayuSnap->final_rw);
        $this->assertSame('10.10.1.11', $bayuSnap->remote_address);
        $this->assertSame('AA:BB:CC:DD:EE:11', $bayuSnap->caller_id);

        $budiSnap = CustomerSnapshot::query()->where('pppoe_username', 'BudiSantoso')->firstOrFail();
        $this->assertFalse($budiSnap->is_standard_format);
        $this->assertTrue($budiSnap->is_overridden);
        $this->assertSame('Budi Santoso', $budiSnap->final_name);
        $this->assertSame('BudiSantoso24KTG', $budiSnap->suggested_username);

        // Second sync: Technician renamed BudiSantoso -> BudiSantoso24KTG with the same MAC AA:BB:CC:DD:EE:01.
        $secondResult = $syncService->syncRouter($this->router, $this->admin->id, 'manual', '2026-12');

        $this->assertSame(1, $secondResult->migratedOverridesCount);
        $this->assertSame(2, $secondResult->batch->total_standard);
        $this->assertSame(1, $secondResult->batch->total_non_standard);

        $budiOverride->refresh();
        $this->assertSame('BudiSantoso24KTG', $budiOverride->migrated_to_username);
        $this->assertNotNull($budiOverride->migrated_at);
    }

    public function test_quick_override_action_in_audit_tab_updates_snapshot_and_creates_override(): void
    {
        $batch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-12',
            'status' => 'success',
            'total_secrets' => 2,
            'total_active' => 2,
            'total_standard' => 1,
            'total_non_standard' => 1,
        ]);

        $standardSnap = CustomerSnapshot::factory()->create([
            'sync_batch_id' => $batch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Bayu24KTG',
            'final_name' => 'Bayu',
            'is_standard_format' => true,
        ]);

        $auditSnap = CustomerSnapshot::factory()->create([
            'sync_batch_id' => $batch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->pmj->id,
            'pppoe_username' => 'SukhediPMJ',
            'caller_id' => '11:22:33:44:55:66',
            'remote_address' => '10.10.2.50',
            'parsed_name' => 'Sukhedi',
            'parsed_rt' => null,
            'parsed_rw' => null,
            'final_name' => 'Sukhedi',
            'final_rt' => null,
            'final_rw' => null,
            'is_standard_format' => false,
            'parse_issue' => 'RT/RW tidak ditemukan sebelum kode kelurahan',
            'is_overridden' => false,
        ]);

        Livewire::test(ListCustomerSnapshots::class)
            ->assertOk()
            ->set('activeTab', 'audit')
            ->assertCanSeeTableRecords([$auditSnap])
            ->assertCanNotSeeTableRecords([$standardSnap])
            ->callTableAction('quick_override', $auditSnap, [
                'display_name' => 'Sukhedi Wibowo',
                'rt' => '3',
                'rw' => '5',
                'kelurahan_id' => $this->pmj->id,
                'notes' => 'Konfirmasi dari penarik iuran',
            ])
            ->assertHasNoTableActionErrors();

        $auditSnap->refresh();
        $this->assertTrue($auditSnap->is_overridden);
        $this->assertSame('Sukhedi Wibowo', $auditSnap->final_name);
        $this->assertSame('03', $auditSnap->final_rt);
        $this->assertSame('05', $auditSnap->final_rw);
        $this->assertSame('SukhediWibowo35PMJ', $auditSnap->suggested_username);

        $this->assertDatabaseHas('customer_overrides', [
            'router_id' => $this->router->id,
            'pppoe_username' => 'SukhediPMJ',
            'caller_id' => '11:22:33:44:55:66',
            'display_name' => 'Sukhedi Wibowo',
            'rt' => '03',
            'rw' => '05',
            'suggested_username' => 'SukhediWibowo35PMJ',
        ]);
    }

    public function test_router_table_sync_action_and_progress_widget_and_history_pages_render(): void
    {
        Http::fake([
            'https://103.10.20.30:1414/rest/ppp/secret' => Http::response([
                ['.id' => '*1', 'name' => 'Bayu24KTG', 'service' => 'pppoe', 'profile' => '20Mbps', 'disabled' => 'false'],
                ['.id' => '*2', 'name' => 'SukhediPMJ', 'service' => 'pppoe', 'profile' => '15Mbps', 'disabled' => 'false'],
            ]),
            'https://103.10.20.30:1414/rest/ppp/active' => Http::response([
                ['name' => 'Bayu24KTG', 'address' => '10.10.1.11', 'caller-id' => 'AA:BB:CC:DD:EE:11', 'uptime' => '1h'],
            ]),
        ]);

        Livewire::test(ListRouters::class)
            ->assertOk()
            ->callTableAction('sync_pppoe', $this->router)
            ->assertNotified();

        $this->assertDatabaseHas('sync_batches', [
            'router_id' => $this->router->id,
            'status' => 'success',
            'total_secrets' => 2,
            'total_standard' => 1,
            'total_non_standard' => 1,
        ]);

        Livewire::test(PopNamingProgressWidget::class)
            ->assertOk()
            ->assertSee('Progress Standarisasi Penamaan per POP')
            ->assertSee('POP Karangtengah (RB5009)')
            ->assertSee('50.0%');

        Livewire::test(ListCustomerOverrides::class)->assertOk();
        Livewire::test(ListSyncBatches::class)->assertOk();
    }

    public function test_bulk_assign_location_updates_multiple_snapshots_in_single_router_pop(): void
    {
        $batch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);

        $snapA = CustomerSnapshot::factory()->create([
            'sync_batch_id' => $batch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => null,
            'pppoe_username' => 'WargaSatu',
            'final_name' => 'Warga Satu',
            'final_rt' => null,
            'final_rw' => null,
            'is_standard_format' => false,
        ]);

        $snapB = CustomerSnapshot::factory()->create([
            'sync_batch_id' => $batch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => null,
            'pppoe_username' => 'WargaDua',
            'final_name' => 'Warga Dua',
            'final_rt' => null,
            'final_rw' => null,
            'is_standard_format' => false,
        ]);

        Livewire::test(ListCustomerSnapshots::class)
            ->callTableBulkAction('bulk_assign_location', [$snapA, $snapB], [
                'kelurahan_id' => $this->pmj->id,
                'rt' => '02',
                'rw' => '04',
            ])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame($this->pmj->id, $snapA->fresh()->kelurahan_id);
        $this->assertSame('WargaSatu24PMJ', $snapA->fresh()->suggested_username);
        $this->assertSame($this->pmj->id, $snapB->fresh()->kelurahan_id);
        $this->assertSame('WargaDua24PMJ', $snapB->fresh()->suggested_username);
    }
}
