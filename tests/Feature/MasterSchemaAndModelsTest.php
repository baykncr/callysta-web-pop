<?php

namespace Tests\Feature;

use App\Models\BackupLog;
use App\Models\CustomerOverride;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MasterSchemaAndModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_six_core_tables_and_relationships_work_together(): void
    {
        $admin = User::factory()->create();

        $kelurahan = Kelurahan::factory()->create([
            'code' => 'ktg',
            'name' => 'Karangtengah',
        ]);

        $this->assertSame('KTG', $kelurahan->code);

        $router = Router::factory()->create([
            'name' => 'POP Karangtengah (RB5009)',
            'area_code' => 'pop-ktg',
            'default_kelurahan_id' => $kelurahan->id,
            'host' => '103.10.20.30',
            'rest_port' => 1414,
            'rest_use_ssl' => true,
            'rest_username' => 'api_user',
            'rest_password' => 'super-secret-rest',
            'ssh_port' => 1010,
            'ssh_username' => 'ssh_backup',
            'ssh_password' => 'super-secret-ssh',
        ]);

        $this->assertSame('POP-KTG', $router->area_code);
        $this->assertSame('https://103.10.20.30:1414/rest', $router->restBaseUrl());
        $this->assertTrue($router->hasSshCredentials());
        $this->assertTrue($router->defaultKelurahan->is($kelurahan));

        $override = CustomerOverride::factory()->create([
            'router_id' => $router->id,
            'pppoe_username' => 'BudiSantoso',
            'caller_id' => 'AA:BB:CC:DD:EE:FF',
            'display_name' => 'Budi Santoso',
            'rt' => '02',
            'rw' => '04',
            'kelurahan_id' => $kelurahan->id,
            'suggested_username' => 'BudiSantoso24KTG',
            'updated_by' => $admin->id,
        ]);

        $batch = SyncBatch::factory()->create([
            'router_id' => $router->id,
            'triggered_by' => $admin->id,
            'period_month' => '2026-12',
            'total_secrets' => 200,
            'total_active' => 185,
            'total_standard' => 150,
            'total_non_standard' => 50,
        ]);

        $this->assertSame(75.0, $batch->standardComplianceRate());

        $snapshot = CustomerSnapshot::factory()->create([
            'sync_batch_id' => $batch->id,
            'router_id' => $router->id,
            'customer_override_id' => $override->id,
            'kelurahan_id' => $kelurahan->id,
            'pppoe_username' => 'BudiSantoso',
            'final_name' => 'Budi Santoso',
            'final_rt' => '02',
            'final_rw' => '04',
            'is_standard_format' => false,
            'is_overridden' => true,
        ]);

        $this->assertSame('RT 02 / RW 04', $snapshot->rtRwLabel());

        $backup = BackupLog::factory()->create([
            'router_id' => $router->id,
            'triggered_by' => $admin->id,
            'file_name' => 'POP-KTG_2026-12-22.rsc',
            'file_size_bytes' => 51200,
            'gdrive_folder_path' => 'Backup-MikroTik/2026-12',
        ]);

        $this->assertSame('50.0 KB', $backup->formattedFileSize());

        $this->assertCount(1, $kelurahan->routers);
        $this->assertCount(1, $router->customerOverrides);
        $this->assertCount(1, $router->syncBatches);
        $this->assertCount(1, $router->customerSnapshots);
        $this->assertCount(1, $router->backupLogs);
        $this->assertTrue($snapshot->customerOverride->is($override));
        $this->assertTrue($snapshot->syncBatch->is($batch));
    }

    public function test_router_credentials_are_encrypted_in_database_and_passwords_are_hidden_in_serialization(): void
    {
        $router = Router::factory()->create([
            'rest_username' => 'mikrotik_api',
            'rest_password' => 'PlainRestPass!123',
            'ssh_username' => 'mikrotik_ssh',
            'ssh_password' => 'PlainSshPass!456',
        ]);

        $raw = DB::table('routers')->where('id', $router->id)->first();

        $this->assertNotNull($raw);
        $this->assertNotSame('mikrotik_api', $raw->rest_username);
        $this->assertNotSame('PlainRestPass!123', $raw->rest_password);
        $this->assertNotSame('mikrotik_ssh', $raw->ssh_username);
        $this->assertNotSame('PlainSshPass!456', $raw->ssh_password);

        $fresh = $router->fresh();
        $this->assertSame('mikrotik_api', $fresh->rest_username);
        $this->assertSame('PlainRestPass!123', $fresh->rest_password);
        $this->assertSame('mikrotik_ssh', $fresh->ssh_username);
        $this->assertSame('PlainSshPass!456', $fresh->ssh_password);

        $serialized = $fresh->toArray();
        $this->assertArrayNotHasKey('rest_password', $serialized);
        $this->assertArrayNotHasKey('ssh_password', $serialized);
    }
}
