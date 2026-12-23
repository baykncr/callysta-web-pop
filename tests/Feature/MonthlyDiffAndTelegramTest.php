<?php

namespace Tests\Feature;

use App\Filament\Pages\PerubahanPelanggan;
use App\Filament\Pages\TelegramSettings;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Models\User;
use App\Services\Analytics\MonthlyCustomerDiffService;
use App\Services\Backup\MikrotikSshClient;
use App\Services\Backup\RouterBackupService;
use App\Services\Mikrotik\MikrotikRestClient;
use App\Services\Mikrotik\MikrotikSyncService;
use App\Services\Notifications\TelegramNotifierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MonthlyDiffAndTelegramTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Kelurahan $ktg;

    private Router $router;

    private string $tempTelegramSettingsFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);

        $this->tempTelegramSettingsFile = storage_path('framework/testing/telegram-settings-'.uniqid('', true).'.enc');
        config([
            'telegram_pop.enabled' => false,
            'telegram_pop.bot_token' => null,
            'telegram_pop.chat_id' => null,
            'telegram_pop.settings_path' => $this->tempTelegramSettingsFile,
            'backup_pop.google_drive.refresh_token' => null,
            'backup_pop.google_drive.token_storage_path' => storage_path('framework/testing/gdrive-'.uniqid('', true).'.enc'),
            'backup_pop.mirror_path' => null,
            'backup_pop.mirror_settings_path' => storage_path('framework/testing/mirror-'.uniqid('', true).'.json'),
        ]);

        $this->ktg = Kelurahan::factory()->create(['code' => 'KTG', 'name' => 'Karangtengah']);

        $this->router = Router::factory()->create([
            'name' => 'POP Karangtengah',
            'area_code' => 'KTG',
            'default_kelurahan_id' => $this->ktg->id,
            'ssh_username' => 'backup_ssh',
            'ssh_password' => 'secret-ssh',
            'is_active' => true,
            'auto_backup_enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempTelegramSettingsFile)) {
            @unlink($this->tempTelegramSettingsFile);
        }

        parent::tearDown();
    }

    public function test_monthly_diff_detects_new_lost_disabled_and_mac_matched_renames_accurately(): void
    {
        // Baseline period: 2026-11
        $novBatch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-11',
            'status' => 'success',
        ]);

        // Stays unchanged
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Bayu24KTG',
            'final_name' => 'Bayu',
            'final_rt' => '02',
            'final_rw' => '04',
            'caller_id' => 'AA:BB:CC:DD:00:01',
            'is_disabled' => false,
        ]);

        // Will be renamed in 2026-12 (same MAC!) -> must NOT count as lost + new
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'SukhediLama',
            'final_name' => 'Sukhedi',
            'caller_id' => 'AA:BB:CC:DD:00:02',
            'is_disabled' => false,
        ]);

        // Will churn / disappear in 2026-12
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Rudi11KTG',
            'final_name' => 'Rudi Berhenti',
            'caller_id' => 'AA:BB:CC:DD:00:03',
            'is_disabled' => false,
        ]);

        // Already disabled in Nov, still disabled in Dec
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Joko33KTG',
            'final_name' => 'Joko Lama Isolir',
            'caller_id' => 'AA:BB:CC:DD:00:04',
            'is_disabled' => true,
        ]);

        // Target period: 2026-12
        $decBatch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);

        // Bayu became newly disabled (isolir) in Dec
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Bayu24KTG',
            'final_name' => 'Bayu',
            'final_rt' => '02',
            'final_rw' => '04',
            'caller_id' => 'AA:BB:CC:DD:00:01',
            'is_disabled' => true,
        ]);

        // Sukhedi renamed to standard format with same MAC
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Sukhedi12KTG',
            'final_name' => 'Sukhedi',
            'final_rt' => '01',
            'final_rw' => '02',
            'caller_id' => 'AA:BB:CC:DD:00:02',
            'is_disabled' => false,
        ]);

        // Joko remains disabled
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Joko33KTG',
            'final_name' => 'Joko Lama Isolir',
            'caller_id' => 'AA:BB:CC:DD:00:04',
            'is_disabled' => true,
        ]);

        // Genuine new installation in Dec
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Siti45KTG',
            'final_name' => 'Siti Baru',
            'final_rt' => '04',
            'final_rw' => '05',
            'caller_id' => 'AA:BB:CC:DD:00:99',
            'is_disabled' => false,
            'is_online' => true,
        ]);

        $service = app(MonthlyCustomerDiffService::class);
        $this->assertSame(['2026-11', '2026-12'], $service->defaultPeriodPair());

        $diff = $service->compare('2026-11', '2026-12', $this->router->id);

        $this->assertSame(4, $diff['total_from']);
        $this->assertSame(4, $diff['total_to']);
        $this->assertSame(0, $diff['net_change']);

        // Only Siti Baru is a true new customer
        $this->assertCount(1, $diff['new_customers']);
        $this->assertSame('Siti45KTG', $diff['new_customers'][0]['pppoe_username']);

        // Only Rudi Berhenti is a true lost customer
        $this->assertCount(1, $diff['lost_customers']);
        $this->assertSame('Rudi11KTG', $diff['lost_customers'][0]['pppoe_username']);

        // Sukhedi matched via MAC as a rename
        $this->assertCount(1, $diff['renamed_customers']);
        $this->assertSame('SukhediLama', $diff['renamed_customers'][0]['old_username']);
        $this->assertSame('Sukhedi12KTG', $diff['renamed_customers'][0]['new_username']);

        // 2 disabled customers, Bayu sorted first as newly_disabled=true
        $this->assertCount(2, $diff['disabled_customers']);
        $this->assertSame('Bayu24KTG', $diff['disabled_customers'][0]['pppoe_username']);
        $this->assertTrue($diff['disabled_customers'][0]['newly_disabled']);
        $this->assertSame('Joko33KTG', $diff['disabled_customers'][1]['pppoe_username']);
        $this->assertFalse($diff['disabled_customers'][1]['newly_disabled']);

        // Report formatting checks
        $waText = $service->formatWhatsappReport($diff, $this->router->id);
        $this->assertStringContainsString('Siti Baru', $waText);
        $this->assertStringContainsString('Rudi Berhenti', $waText);
        $this->assertStringContainsString('SukhediLama → *Sukhedi12KTG*', $waText);

        $tgHtml = $service->formatTelegramReport($diff, $this->router->id);
        $this->assertStringContainsString('Pasang Baru: <b>1</b>', $tgHtml);
        $this->assertStringContainsString('Hilang / Berhenti: <b>1</b>', $tgHtml);
        $this->assertStringContainsString('Rename via MAC: <b>1</b>', $tgHtml);
    }

    public function test_perubahan_pelanggan_page_renders_switches_tabs_and_sends_to_telegram(): void
    {
        $novBatch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-11',
            'status' => 'success',
        ]);
        $decBatch = SyncBatch::factory()->create([
            'router_id' => $this->router->id,
            'period_month' => '2026-12',
            'status' => 'success',
        ]);

        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $novBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Lama11KTG',
            'final_name' => 'Pelanggan Berhenti',
        ]);
        CustomerSnapshot::factory()->create([
            'sync_batch_id' => $decBatch->id,
            'router_id' => $this->router->id,
            'kelurahan_id' => $this->ktg->id,
            'pppoe_username' => 'Baru22KTG',
            'final_name' => 'Pelanggan Pasang Baru',
        ]);

        app(TelegramNotifierService::class)->saveSettings([
            'enabled' => true,
            'bot_token' => '123456:TEST-TOKEN',
            'chat_id' => '-100999888',
        ]);

        Http::fake([
            'https://api.telegram.org/bot123456:TEST-TOKEN/sendMessage' => Http::response(['ok' => true]),
        ]);

        Livewire::test(PerubahanPelanggan::class)
            ->assertOk()
            ->assertSee('Pelanggan Pasang Baru')
            ->call('setBucket', 'lost')
            ->assertSet('activeBucket', 'lost')
            ->assertSee('Pelanggan Berhenti')
            ->call('sendToTelegram')
            ->assertNotified();

        Http::assertSent(fn (Request $req): bool => str_contains($req->url(), '/bot123456:TEST-TOKEN/sendMessage')
            && $req['chat_id'] === '-100999888'
            && str_contains((string) $req['text'], 'LAPORAN PERUBAHAN BULANAN'));
    }

    public function test_telegram_settings_page_encrypts_token_detects_chats_and_sends_test_message(): void
    {
        Http::fake([
            'https://api.telegram.org/bot999888:SECRET-BOT/getUpdates' => Http::response([
                'ok' => true,
                'result' => [
                    [
                        'update_id' => 1,
                        'message' => [
                            'chat' => [
                                'id' => -1001234567890,
                                'title' => 'NOC Callysta Purwokerto',
                                'type' => 'supergroup',
                            ],
                        ],
                    ],
                ],
            ]),
            'https://api.telegram.org/bot999888:SECRET-BOT/sendMessage' => Http::response(['ok' => true]),
        ]);

        Livewire::test(TelegramSettings::class)
            ->assertOk()
            ->set('data.enabled', true)
            ->set('data.bot_token', '999888:SECRET-BOT')
            ->call('detectChatId')
            ->assertSet('detectedChats.0.chat_id', '-1001234567890')
            ->assertSee('NOC Callysta Purwokerto')
            ->call('pickChatId', '-1001234567890')
            ->assertSet('data.chat_id', '-1001234567890')
            ->call('saveSettings')
            ->assertSet('data.bot_token', '')
            ->assertNotified()
            ->call('sendTestMessage')
            ->assertNotified();

        $this->assertFileExists($this->tempTelegramSettingsFile);
        $this->assertStringNotContainsString('999888:SECRET-BOT', (string) file_get_contents($this->tempTelegramSettingsFile));
        $this->assertTrue(app(TelegramNotifierService::class)->isReady());

        Http::assertSent(fn (Request $req): bool => str_contains($req->url(), '/sendMessage')
            && $req['chat_id'] === '-1001234567890'
            && str_contains((string) $req['text'], 'TEST KONEKSI BERHASIL'));
    }

    public function test_backup_and_sync_services_automatically_notify_telegram_on_events(): void
    {
        Storage::fake('local');

        app(TelegramNotifierService::class)->saveSettings([
            'enabled' => true,
            'bot_token' => '777111:AUTO-ALERT',
            'chat_id' => '555444333',
            'notify_backup_success' => true,
            'notify_backup_failed' => true,
            'notify_sync_failed' => true,
            'notify_sync_summary' => true,
        ]);

        Http::fake([
            'https://api.telegram.org/bot777111:AUTO-ALERT/sendMessage' => Http::response(['ok' => true]),
        ]);

        // 1) Backup success triggers Telegram notification
        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn("# backup ok\n/system identity set name=KTG\n");
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        app(RouterBackupService::class)->runBackupNow($this->router, $this->admin->id, 'manual');

        // 2) Sync failure triggers Telegram alert
        $restMock = Mockery::mock(MikrotikRestClient::class);
        $restMock->shouldReceive('fetchPppSecrets')->once()->andThrow(new RuntimeException('Connection timed out'));
        $this->app->instance(MikrotikRestClient::class, $restMock);

        try {
            app(MikrotikSyncService::class)->syncRouter($this->router, $this->admin->id, '2026-12');
            $this->fail('Expected RuntimeException on sync failure');
        } catch (RuntimeException) {
            // Expected
        }

        Http::assertSent(fn (Request $req): bool => str_contains((string) $req['text'], '[BACKUP .RSC BERHASIL]'));
        Http::assertSent(fn (Request $req): bool => str_contains((string) $req['text'], '[ALERT: SYNC PPPoE GAGAL]')
            && str_contains((string) $req['text'], 'Connection timed out'));
    }
}
