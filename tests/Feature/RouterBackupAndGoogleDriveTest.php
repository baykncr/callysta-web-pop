<?php

namespace Tests\Feature;

use App\Filament\Pages\BackupSettings;
use App\Filament\Resources\BackupLogs\Pages\ListBackupLogs;
use App\Filament\Resources\Routers\Pages\ListRouters;
use App\Jobs\BackupRouterJob;
use App\Models\BackupLog;
use App\Models\Router;
use App\Models\User;
use App\Services\Backup\GoogleDriveClient;
use App\Services\Backup\MikrotikSshClient;
use App\Services\Backup\RouterBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class RouterBackupAndGoogleDriveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Router $router;

    private string $tempTokenFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);

        $this->tempTokenFile = storage_path('framework/testing/gdrive-token-'.uniqid('', true).'.enc');
        config([
            'backup_pop.google_drive.client_id' => 'test-client-id.apps.googleusercontent.com',
            'backup_pop.google_drive.client_secret' => 'test-client-secret',
            'backup_pop.google_drive.refresh_token' => 'test-refresh-token',
            'backup_pop.google_drive.root_folder' => 'Backup-MikroTik',
            'backup_pop.google_drive.token_storage_path' => $this->tempTokenFile,
            'backup_pop.mirror_path' => null,
            'backup_pop.mirror_settings_path' => storage_path('framework/testing/mirror-'.uniqid('', true).'.json'),
        ]);

        $this->router = Router::factory()->create([
            'name' => 'POP Karangtengah (RB5009)',
            'area_code' => 'KTG',
            'host' => '103.10.20.30',
            'ssh_port' => 1010,
            'ssh_username' => 'backup_ssh',
            'ssh_password' => 'ssh-secret-123',
            'is_active' => true,
            'auto_backup_enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempTokenFile)) {
            @unlink($this->tempTokenFile);
        }

        parent::tearDown();
    }

    public function test_backup_streams_rsc_saves_locally_and_uploads_to_google_drive_folder_structure(): void
    {
        Storage::fake('local');

        $sampleRsc = "# 2026-12-22 by RouterOS 7.16\n/system identity\nset name=RB5009-KTG\n/ppp secret\nadd name=Bayu24KTG password=rahasia\n";

        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')
            ->once()
            ->with(Mockery::on(fn (Router $r): bool => $r->id === $this->router->id))
            ->andReturn($sampleRsc);
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.fake-access-token',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/drive/v3/files*' => Http::sequence()
                ->push(['files' => []]) // find Backup-MikroTik -> not found
                ->push(['id' => 'folder-root-id']) // create Backup-MikroTik
                ->push(['files' => []]) // find YYYY-MM -> not found
                ->push(['id' => 'folder-month-id']) // create YYYY-MM
                ->push(['files' => []]), // find existing .rsc -> not found
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response([
                'id' => 'gdrive-file-999',
                'name' => 'KTG_'.now()->format('Y-m-d').'.rsc',
                'webViewLink' => 'https://drive.google.com/file/d/gdrive-file-999/view',
            ]),
        ]);

        $log = app(RouterBackupService::class)->runBackupNow($this->router, $this->admin->id, 'manual');

        $expectedMonth = now()->format('Y-m');
        $expectedFile = 'KTG_'.now()->format('Y-m-d').'.rsc';
        $expectedLocalPath = "backups/{$expectedMonth}/{$expectedFile}";

        $this->assertSame('uploaded', $log->status);
        $this->assertSame($expectedFile, $log->file_name);
        $this->assertSame($expectedLocalPath, $log->local_path);
        $this->assertSame(strlen($sampleRsc), $log->file_size_bytes);
        $this->assertSame(hash('sha256', $sampleRsc), $log->sha256_hash);
        $this->assertSame("Backup-MikroTik/{$expectedMonth}", $log->gdrive_folder_path);
        $this->assertSame('gdrive-file-999', $log->gdrive_file_id);
        $this->assertSame('https://drive.google.com/file/d/gdrive-file-999/view', $log->gdrive_web_url);
        $this->assertNotNull($log->gdrive_uploaded_at);
        $this->assertNotNull($this->router->fresh()->last_backed_up_at);

        Storage::disk('local')->assertExists($expectedLocalPath);
        $this->assertSame($sampleRsc, Storage::disk('local')->get($expectedLocalPath));
    }

    public function test_backup_preserves_local_file_when_google_drive_is_disconnected_and_allows_retry_upload(): void
    {
        Storage::fake('local');
        config(['backup_pop.google_drive.refresh_token' => null]);

        $sampleRsc = "# local-only export\n/system identity set name=RB5009-KTG\n";

        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn($sampleRsc);
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        $service = app(RouterBackupService::class);
        $log = $service->runBackupNow($this->router, $this->admin->id, 'manual');

        $this->assertSame('local_saved', $log->status);
        $this->assertNull($log->gdrive_file_id);
        Storage::disk('local')->assertExists((string) $log->local_path);

        // Now connect Google Drive and retry upload of the existing local backup log.
        config(['backup_pop.google_drive.refresh_token' => 'reconnected-refresh-token']);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.retry']),
            'https://www.googleapis.com/drive/v3/files*' => Http::sequence()
                ->push(['files' => [['id' => 'folder-root-id']]])
                ->push(['files' => [['id' => 'folder-month-id']]])
                ->push(['files' => []]),
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response([
                'id' => 'gdrive-retry-123',
                'webViewLink' => 'https://drive.google.com/file/d/gdrive-retry-123/view',
            ]),
        ]);

        $uploaded = $service->uploadExistingLogToGoogleDrive($log);

        $this->assertSame('uploaded', $uploaded->status);
        $this->assertSame('gdrive-retry-123', $uploaded->gdrive_file_id);
    }

    public function test_artisan_pop_backup_dispatches_queue_jobs_only_for_eligible_routers(): void
    {
        Queue::fake();

        // Disabled auto-backup router (should be skipped)
        Router::factory()->create([
            'area_code' => 'SKIP1',
            'is_active' => true,
            'auto_backup_enabled' => false,
            'ssh_username' => 'ssh_user',
            'ssh_password' => 'ssh_pass',
        ]);

        // Missing SSH credentials router (should be skipped)
        Router::factory()->create([
            'area_code' => 'SKIP2',
            'is_active' => true,
            'auto_backup_enabled' => true,
            'ssh_username' => null,
            'ssh_password' => null,
        ]);

        $exitCode = Artisan::call('pop:backup');

        $this->assertSame(0, $exitCode);
        Queue::assertPushed(BackupRouterJob::class, 1);
        $this->assertDatabaseCount('backup_logs', 1);
        $this->assertDatabaseHas('backup_logs', [
            'router_id' => $this->router->id,
            'trigger_type' => 'scheduled',
            'status' => 'queued',
        ]);
    }

    public function test_google_drive_oauth_connect_and_callback_persists_encrypted_refresh_token(): void
    {
        config(['backup_pop.google_drive.refresh_token' => null]);

        $connectResponse = $this->get(route('google-drive.connect'));
        $connectResponse->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', (string) $connectResponse->headers->get('Location'));

        $state = session('gdrive_oauth_state');
        $this->assertNotEmpty($state);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.initial',
                'refresh_token' => '1//new-oauth-refresh-token',
                'expires_in' => 3600,
            ]),
        ]);

        $callbackResponse = $this->get(route('google-drive.callback', [
            'state' => $state,
            'code' => '4/fake-auth-code',
        ]));

        $callbackResponse->assertRedirect(BackupSettings::getUrl());
        $this->assertFileExists($this->tempTokenFile);
        $this->assertStringNotContainsString('1//new-oauth-refresh-token', (string) file_get_contents($this->tempTokenFile));
        $this->assertTrue(app(GoogleDriveClient::class)->isConnected());
    }

    public function test_filament_backup_actions_logs_and_settings_pages_render_and_queue_backup(): void
    {
        Queue::fake();
        Storage::fake('local');
        config(['backup_pop.google_drive.refresh_token' => null]);

        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn("# direct ui backup\n/system identity set name=KTG\n");
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        Livewire::test(ListRouters::class)
            ->assertOk()
            ->callTableAction('backup_rsc', $this->router)
            ->assertNotified()
            ->callAction('backup_all_active')
            ->assertNotified();

        Queue::assertPushed(BackupRouterJob::class, 1);

        $localPath = 'backups/2026-12/KTG_2026-12-22.rsc';
        Storage::disk('local')->put($localPath, "# test backup\n");

        $log = BackupLog::factory()->create([
            'router_id' => $this->router->id,
            'status' => 'local_saved',
            'file_name' => 'KTG_2026-12-22.rsc',
            'local_path' => $localPath,
            'gdrive_web_url' => null,
        ]);

        Livewire::test(ListBackupLogs::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$log])
            ->callTableAction('download_local', $log)
            ->assertFileDownloaded('KTG_2026-12-22.rsc');

        Livewire::test(BackupSettings::class)
            ->assertOk()
            ->assertSee('Google Drive for Desktop / Folder Lokal')
            ->assertSee('Backup-MikroTik');
    }

    public function test_backup_mirrors_automatically_to_google_drive_desktop_folder_without_oauth(): void
    {
        Storage::fake('local');
        config(['backup_pop.google_drive.refresh_token' => null]);

        $mirrorDir = storage_path('framework/testing/fake-gdrive-'.uniqid('', true));
        config(['backup_pop.mirror_path' => $mirrorDir]);

        $sampleRsc = "# mirrored to GDrive Desktop\n/system identity set name=RB5009-KSTR\n";
        $sshMock = Mockery::mock(MikrotikSshClient::class);
        $sshMock->shouldReceive('exportSensitive')->once()->andReturn($sampleRsc);
        $this->app->instance(MikrotikSshClient::class, $sshMock);

        $log = app(RouterBackupService::class)->runBackupNow($this->router, $this->admin->id, 'manual');

        $expectedMonth = now()->format('Y-m');
        $expectedFile = 'KTG_'.now()->format('Y-m-d').'.rsc';
        $expectedMirrorFile = $mirrorDir.DIRECTORY_SEPARATOR.$expectedMonth.DIRECTORY_SEPARATOR.$expectedFile;

        $this->assertSame('uploaded', $log->status);
        $this->assertFileExists($expectedMirrorFile);
        $this->assertSame($sampleRsc, file_get_contents($expectedMirrorFile));

        @unlink($expectedMirrorFile);
        @rmdir($mirrorDir.DIRECTORY_SEPARATOR.$expectedMonth);
        @rmdir($mirrorDir);
    }
}
