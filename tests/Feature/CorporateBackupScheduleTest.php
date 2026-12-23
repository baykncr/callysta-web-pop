<?php

namespace Tests\Feature;

use App\Filament\Resources\Routers\Pages\CreateRouter;
use App\Filament\Resources\Routers\Pages\ListRouters;
use App\Jobs\BackupRouterJob;
use App\Models\Router;
use App\Models\User;
use App\Services\Backup\MikrotikSshClient;
use App\Services\Backup\RouterBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class CorporateBackupScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);

        config([
            'backup_pop.google_drive.refresh_token' => null,
            'backup_pop.google_drive.token_storage_path' => storage_path('framework/testing/gdrive-corp-'.uniqid('', true).'.enc'),
            'backup_pop.mirror_path' => null,
            'backup_pop.mirror_settings_path' => storage_path('framework/testing/mirror-corp-'.uniqid('', true).'.json'),
        ]);
    }

    public function test_can_create_corporate_backup_only_router_without_rest_api_credentials(): void
    {
        Livewire::test(CreateRouter::class)
            ->fillForm([
                'router_type' => Router::TYPE_CORPORATE_BACKUP,
                'name' => 'RSUD Banyumas',
                'area_code' => 'corp-rsud',
                'host' => '198.51.100.88',
                'is_active' => true,
                'auto_backup_enabled' => true,
                'backup_frequency' => Router::FREQ_MONTHLY,
                'backup_day_of_month' => 15,
                'ssh_port' => 1010,
                'ssh_username' => 'backup_rsud',
                'ssh_password' => 'SshCorp#2026',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $router = Router::query()->where('area_code', 'CORP-RSUD')->first();

        $this->assertNotNull($router);
        $this->assertTrue($router->isCorporateBackup());
        $this->assertFalse($router->isPopPppoe());
        $this->assertNull($router->rest_username);
        $this->assertNull($router->rest_password);
        $this->assertSame(Router::FREQ_MONTHLY, $router->backup_frequency);
        $this->assertSame(15, $router->backup_day_of_month);
        $this->assertSame('Bulanan (Tgl 15)', $router->backupScheduleLabel());
    }

    public function test_corporate_backup_writes_to_dedicated_korporat_client_folder_and_dmy_filename(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 2, 0, 0, 'Asia/Jakarta'));

        $mirrorDir = storage_path('framework/testing/corp-mirror-'.uniqid('', true));
        config(['backup_pop.mirror_path' => $mirrorDir]);

        $corp = Router::factory()->create([
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'name' => 'SMK Kesatriaan',
            'area_code' => 'CORP-SMK',
            'rest_username' => null,
            'rest_password' => null,
            'ssh_username' => 'ssh_smk',
            'ssh_password' => 'secret_smk',
            'backup_frequency' => Router::FREQ_WEEKLY,
            'backup_day_of_week' => 7,
        ]);

        $sampleRsc = "# Corporate MikroTik Backup\n/system identity set name=SMK-Kesatriaan\n";
        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn($sampleRsc);
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        $log = app(RouterBackupService::class)->runBackupNow($corp, $this->admin->id, 'scheduled');

        $expectedFileName = 'SMKKesatriaan-23122026.rsc';
        $expectedLocalPath = "backups/Korporat/SMK Kesatriaan/{$expectedFileName}";
        $expectedMirrorPath = $mirrorDir
            .DIRECTORY_SEPARATOR.'Korporat'
            .DIRECTORY_SEPARATOR.'SMK Kesatriaan'
            .DIRECTORY_SEPARATOR.$expectedFileName;

        $this->assertSame('uploaded', $log->status);
        $this->assertSame($expectedFileName, $log->file_name);
        $this->assertSame($expectedLocalPath, $log->local_path);
        Storage::disk('local')->assertExists($expectedLocalPath);
        $this->assertFileExists($expectedMirrorPath);
        $this->assertSame($sampleRsc, file_get_contents($expectedMirrorPath));

        @unlink($expectedMirrorPath);
        @rmdir($mirrorDir.DIRECTORY_SEPARATOR.'Korporat'.DIRECTORY_SEPARATOR.'SMK Kesatriaan');
        @rmdir($mirrorDir.DIRECTORY_SEPARATOR.'Korporat');
        @rmdir($mirrorDir);
        Carbon::setTestNow();
    }

    public function test_pop_backup_command_respects_daily_weekly_and_monthly_schedules_and_force_flag(): void
    {
        Queue::fake();

        // Wednesday, 2026-12-23 (ISO dayOfWeekIso = 3, day = 23)
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 2, 0, 0, 'Asia/Jakarta'));

        $dailyPop = Router::factory()->create([
            'area_code' => 'POP-DAY',
            'router_type' => Router::TYPE_POP_PPPOE,
            'backup_frequency' => Router::FREQ_DAILY,
        ]);

        $weeklyWedDue = Router::factory()->create([
            'area_code' => 'CORP-WED',
            'name' => 'PT Rabu Jaya',
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'backup_frequency' => Router::FREQ_WEEKLY,
            'backup_day_of_week' => 3, // Rabu -> due!
        ]);

        $weeklySunNotDue = Router::factory()->create([
            'area_code' => 'CORP-SUN',
            'name' => 'PT Minggu Jaya',
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'backup_frequency' => Router::FREQ_WEEKLY,
            'backup_day_of_week' => 7, // Minggu -> NOT due
        ]);

        $monthly23Due = Router::factory()->create([
            'area_code' => 'CORP-M23',
            'name' => 'Klinik Tgl 23',
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'backup_frequency' => Router::FREQ_MONTHLY,
            'backup_day_of_month' => 23, // Tgl 23 -> due!
        ]);

        $monthly01NotDue = Router::factory()->create([
            'area_code' => 'CORP-M01',
            'name' => 'Klinik Tgl 1',
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'backup_frequency' => Router::FREQ_MONTHLY,
            'backup_day_of_month' => 1, // Tgl 1 -> NOT due
        ]);

        $exitCode = Artisan::call('pop:backup');

        $this->assertSame(0, $exitCode);
        // Only 3 routers are due today: dailyPop, weeklyWedDue, monthly23Due
        Queue::assertPushed(BackupRouterJob::class, 3);
        $this->assertDatabaseHas('backup_logs', ['router_id' => $dailyPop->id]);
        $this->assertDatabaseHas('backup_logs', ['router_id' => $weeklyWedDue->id]);
        $this->assertDatabaseHas('backup_logs', ['router_id' => $monthly23Due->id]);
        $this->assertDatabaseMissing('backup_logs', ['router_id' => $weeklySunNotDue->id]);
        $this->assertDatabaseMissing('backup_logs', ['router_id' => $monthly01NotDue->id]);

        // With --force, all 5 routers are queued
        Artisan::call('pop:backup', ['--force' => true]);
        Queue::assertPushed(BackupRouterJob::class, 8); // 3 + 5

        Carbon::setTestNow();
    }

    public function test_pop_sync_command_and_router_table_hide_pppoe_actions_for_corporate_routers(): void
    {
        $corp = Router::factory()->create([
            'area_code' => 'CORP-ONLY',
            'name' => 'Hotel Purwokerto',
            'router_type' => Router::TYPE_CORPORATE_BACKUP,
            'rest_username' => null,
            'rest_password' => null,
        ]);

        // pop:sync should find 0 POP PPPoE routers and not try to sync corporate router
        $exitCode = Artisan::call('pop:sync');
        $this->assertSame(1, $exitCode);
        $this->assertDatabaseCount('sync_batches', 0);

        // Table hides Test API and Sync PPPoE actions on corporate rows, while keeping Backup .rsc visible
        Livewire::test(ListRouters::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$corp])
            ->assertTableActionHidden('test_connection', $corp)
            ->assertTableActionHidden('sync_pppoe', $corp)
            ->assertTableActionVisible('backup_rsc', $corp);
    }

    public function test_school_backup_only_router_writes_to_dedicated_sekolah_folder_and_skips_pppoe_sync(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 2, 0, 0, 'Asia/Jakarta'));

        $mirrorDir = storage_path('framework/testing/school-mirror-'.uniqid('', true));
        config(['backup_pop.mirror_path' => $mirrorDir]);

        Livewire::test(CreateRouter::class)
            ->fillForm([
                'router_type' => Router::TYPE_SCHOOL_BACKUP,
                'name' => 'SMAN 1 Purwokerto',
                'area_code' => 'sch-sman1',
                'host' => '198.51.100.99',
                'is_active' => true,
                'auto_backup_enabled' => true,
                'backup_frequency' => Router::FREQ_WEEKLY,
                'backup_day_of_week' => 1,
                'ssh_port' => 1010,
                'ssh_username' => 'ssh_sman1',
                'ssh_password' => 'SshSchool#2026',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $school = Router::query()->where('area_code', 'SCH-SMAN1')->first();
        $this->assertNotNull($school);
        $this->assertTrue($school->isSchoolBackup());
        $this->assertTrue($school->isBackupOnly());
        $this->assertFalse($school->isPopPppoe());
        $this->assertSame('Mingguan (Senin)', $school->backupScheduleLabel());

        $sampleRsc = "# School MikroTik Backup\n/system identity set name=SMAN1-PWT\n";
        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn($sampleRsc);
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        $log = app(RouterBackupService::class)->runBackupNow($school, $this->admin->id, 'scheduled');

        $expectedFileName = 'SMAN1Purwokerto-23122026.rsc';
        $expectedLocalPath = "backups/Sekolah/SMAN 1 Purwokerto/{$expectedFileName}";
        $expectedMirrorPath = $mirrorDir
            .DIRECTORY_SEPARATOR.'Sekolah'
            .DIRECTORY_SEPARATOR.'SMAN 1 Purwokerto'
            .DIRECTORY_SEPARATOR.$expectedFileName;

        $this->assertSame('uploaded', $log->status);
        $this->assertSame($expectedFileName, $log->file_name);
        $this->assertSame($expectedLocalPath, $log->local_path);
        Storage::disk('local')->assertExists($expectedLocalPath);
        $this->assertFileExists($expectedMirrorPath);

        // Skipped by pop:sync & hides PPPoE actions in table
        $this->assertSame(1, Artisan::call('pop:sync'));
        Livewire::test(ListRouters::class)
            ->assertOk()
            ->assertTableActionHidden('test_connection', $school)
            ->assertTableActionHidden('sync_pppoe', $school)
            ->assertTableActionVisible('backup_rsc', $school);

        @unlink($expectedMirrorPath);
        @rmdir($mirrorDir.DIRECTORY_SEPARATOR.'Sekolah'.DIRECTORY_SEPARATOR.'SMAN 1 Purwokerto');
        @rmdir($mirrorDir.DIRECTORY_SEPARATOR.'Sekolah');
        @rmdir($mirrorDir);
        Carbon::setTestNow();
    }

    public function test_ssh_test_action_and_backup_database_notifications_report_success_and_failure(): void
    {
        Storage::fake('local');

        $router = Router::factory()->create([
            'router_type' => Router::TYPE_SCHOOL_BACKUP,
            'name' => 'SMK N 2 Cilacap',
            'area_code' => 'SMK2CLP',
            'host' => '198.51.100.62',
            'ssh_port' => 1010,
            'ssh_username' => 'ssh_user',
            'ssh_password' => 'ssh_pass',
        ]);

        // 1) Test SSH action: success + failure notifications
        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('testConnection')->once()->andReturn('SMK-N-2-CILACAP');
        $sshMock->shouldReceive('testConnection')->once()->andThrow(new \RuntimeException('Connection refused (10061)'));
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn("# backup ok\n/system identity set name=SMK2\n");
        $sshMock->shouldReceive('exportSensitive')->once()->andThrow(new \RuntimeException('Cannot connect to 198.51.100.62:1010'));
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        Livewire::test(ListRouters::class)
            ->callTableAction('test_ssh', $router)
            ->assertNotified('SSH Terhubung: SMK-N-2-CILACAP')
            ->callTableAction('test_ssh', $router)
            ->assertNotified('SSH Gagal Konek (SMK2CLP)');

        // 2) Backup success writes database notification to bell center
        app(RouterBackupService::class)->runBackupNow($router, $this->admin->id, 'manual');
        $this->assertDatabaseCount('notifications', 1);
        $firstNotif = $this->admin->fresh()->notifications()->first();
        $this->assertStringContainsString('Backup .rsc Berhasil', (string) ($firstNotif->data['title'] ?? ''));

        // 3) Backup failure writes danger database notification to bell center
        try {
            app(RouterBackupService::class)->runBackupNow($router, $this->admin->id, 'manual');
            $this->fail('Expected RuntimeException on SSH failure');
        } catch (\RuntimeException) {
            // Expected
        }

        $this->assertDatabaseCount('notifications', 2);
        $titles = $this->admin->fresh()->notifications()->get()->pluck('data.title')->all();
        $this->assertTrue(
            collect($titles)->contains(fn (mixed $title): bool => is_string($title) && str_contains($title, 'SSH / Backup Gagal')),
            'Expected a database notification containing "SSH / Backup Gagal", got: '.implode(', ', array_map('strval', $titles))
        );
    }
}
