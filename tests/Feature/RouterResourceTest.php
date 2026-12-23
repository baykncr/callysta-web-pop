<?php

namespace Tests\Feature;

use App\Filament\Resources\Routers\Pages\CreateRouter;
use App\Filament\Resources\Routers\Pages\EditRouter;
use App\Filament\Resources\Routers\Pages\ListRouters;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\User;
use App\Services\Mikrotik\MikrotikSetupScriptGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RouterResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_can_list_routers(): void
    {
        $routers = Router::factory()->count(2)->create();

        Livewire::test(ListRouters::class)
            ->assertOk()
            ->assertCanSeeTableRecords($routers);
    }

    public function test_can_create_router_pop_with_encrypted_credentials(): void
    {
        $kelurahan = Kelurahan::factory()->create([
            'code' => 'KTG',
            'name' => 'Karangtengah',
        ]);

        Livewire::test(CreateRouter::class)
            ->fillForm([
                'name' => 'POP Karangtengah (RB5009)',
                'area_code' => 'ktg',
                'default_kelurahan_id' => $kelurahan->id,
                'host' => '103.10.10.1',
                'rest_port' => 1414,
                'rest_use_ssl' => true,
                'rest_verify_ssl' => false,
                'rest_username' => 'rest_ro',
                'rest_password' => 'RestSecret#2026',
                'ssh_port' => 1010,
                'ssh_username' => 'ssh_backup',
                'ssh_password' => 'SshSecret#2026',
                'is_active' => true,
                'auto_backup_enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $router = Router::query()->where('area_code', 'KTG')->first();

        $this->assertNotNull($router);
        $this->assertSame('POP Karangtengah (RB5009)', $router->name);
        $this->assertSame(1414, $router->rest_port);
        $this->assertSame(1010, $router->ssh_port);
        $this->assertSame('rest_ro', $router->rest_username);
        $this->assertSame('RestSecret#2026', $router->rest_password);
        $this->assertSame('ssh_backup', $router->ssh_username);
        $this->assertSame('SshSecret#2026', $router->ssh_password);
    }

    public function test_editing_router_without_password_preserves_existing_encrypted_passwords(): void
    {
        $router = Router::factory()->create([
            'area_code' => 'PMJ',
            'rest_password' => 'KeepRestPass',
            'ssh_password' => 'KeepSshPass',
        ]);

        Livewire::test(EditRouter::class, ['record' => $router->getRouteKey()])
            ->assertSchemaStateSet([
                'area_code' => 'PMJ',
                'rest_password' => null,
                'ssh_password' => null,
            ])
            ->fillForm([
                'name' => 'POP Pamijen Updated',
                'rest_port' => 1415,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $router->fresh();

        $this->assertSame('POP Pamijen Updated', $fresh->name);
        $this->assertSame(1415, $fresh->rest_port);
        $this->assertSame('KeepRestPass', $fresh->rest_password);
        $this->assertSame('KeepSshPass', $fresh->ssh_password);
    }

    public function test_cli_script_generator_tailors_commands_for_pop_and_backup_only_routers(): void
    {
        $generator = app(MikrotikSetupScriptGenerator::class);

        $pop = Router::factory()->create([
            'router_type' => Router::TYPE_POP_PPPOE,
            'area_code' => 'BTRS',
            'rest_port' => 1444,
            'ssh_port' => 1010,
            'rest_username' => 'callysta_ro',
            'ssh_username' => 'callysta_ssh',
            'rest_password' => 'SuperSecretRest123',
            'ssh_password' => 'SuperSecretSsh123',
        ]);

        $popScript = $generator->generateForRouter($pop, '203.0.113.10', true);
        $this->assertTrue($popScript['is_pop']);
        $allPopCmds = implode("\n", array_column($popScript['steps'], 'command'));
        $this->assertStringContainsString('/certificate/add name=callysta-rest-ssl common-name=pop-btrs', $allPopCmds);
        $this->assertStringContainsString('key-usage=key-cert-sign,crl-sign,digital-signature,key-encipherment,tls-server', $allPopCmds);
        $this->assertStringContainsString('/ip/service/set www-ssl disabled=no port=1444 certificate=callysta-rest-ssl tls-version=any address=203.0.113.10/32', $allPopCmds);
        $this->assertStringContainsString('/ip/service/set ssh disabled=no port=1010 address=203.0.113.10/32', $allPopCmds);
        // Never leak plaintext stored passwords into client-rendered CLI scripts
        $this->assertStringNotContainsString('SuperSecretRest123', $allPopCmds);
        $this->assertStringNotContainsString('SuperSecretSsh123', $allPopCmds);

        $school = Router::factory()->create([
            'router_type' => Router::TYPE_SCHOOL_BACKUP,
            'area_code' => 'SMK2CLP',
            'name' => 'SMK N 2 Cilacap',
            'ssh_port' => 1022,
            'ssh_username' => 'backup_smk',
        ]);

        $schoolScript = $generator->generateForRouter($school, '203.0.113.10', true);
        $this->assertFalse($schoolScript['is_pop']);
        $allSchoolCmds = implode("\n", array_column($schoolScript['steps'], 'command'));
        $this->assertStringContainsString('/ip service set ssh disabled=no port=1022 address=203.0.113.10/32', $allSchoolCmds);
        $this->assertStringNotContainsString('www-ssl', $allSchoolCmds);
        $this->assertStringNotContainsString('/certificate/', $allSchoolCmds);

        Livewire::test(ListRouters::class)
            ->assertOk()
            ->assertTableActionVisible('script_cli', $pop)
            ->assertTableActionVisible('script_cli', $school);
    }
}
