<?php

namespace Tests\Feature;

use App\Filament\Resources\Kelurahans\KelurahanResource;
use App\Filament\Resources\Kelurahans\Pages\CreateKelurahan;
use App\Filament\Resources\Kelurahans\Pages\EditKelurahan;
use App\Filament\Resources\Kelurahans\Pages\ListKelurahans;
use App\Models\Kelurahan;
use App\Models\User;
use App\Services\WilayahLookupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class KelurahanResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_can_list_kelurahans(): void
    {
        $kelurahans = Kelurahan::factory()->count(3)->create();

        Livewire::test(ListKelurahans::class)
            ->assertOk()
            ->assertCanSeeTableRecords($kelurahans);
    }

    public function test_can_create_kelurahan_and_normalize_code(): void
    {
        Livewire::test(CreateKelurahan::class)
            ->fillForm([
                'code' => 'ktg',
                'name' => 'Karangtengah',
                'kecamatan' => 'Baturraden',
                'kota_kabupaten' => 'Banyumas',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(KelurahanResource::getUrl('index'));

        $this->assertDatabaseHas('kelurahans', [
            'code' => 'KTG',
            'name' => 'Karangtengah',
            'kecamatan' => 'Baturraden',
            'is_active' => true,
        ]);
    }

    public function test_can_edit_kelurahan(): void
    {
        $kelurahan = Kelurahan::factory()->create([
            'code' => 'PMJ',
            'name' => 'Pamijen Lama',
        ]);

        Livewire::test(EditKelurahan::class, ['record' => $kelurahan->getRouteKey()])
            ->assertSchemaStateSet([
                'code' => 'PMJ',
                'name' => 'Pamijen Lama',
            ])
            ->fillForm([
                'name' => 'Pamijen Baru',
                'is_active' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(KelurahanResource::getUrl('index'));

        $this->assertDatabaseHas('kelurahans', [
            'id' => $kelurahan->id,
            'code' => 'PMJ',
            'name' => 'Pamijen Baru',
            'is_active' => false,
        ]);
    }

    public function test_validates_unique_kelurahan_code(): void
    {
        Kelurahan::factory()->create(['code' => 'SKW']);

        Livewire::test(CreateKelurahan::class)
            ->fillForm([
                'code' => 'SKW',
                'name' => 'Duplikat',
            ])
            ->call('create')
            ->assertHasFormErrors(['code' => 'unique']);
    }

    public function test_wilayah_lookup_searches_banyumas_and_autofills_kecamatan_and_kabupaten(): void
    {
        $service = app(WilayahLookupService::class);
        $results = $service->search('Karangnangka');

        $this->assertNotEmpty($results);
        $firstId = (string) array_key_first($results);
        $firstRecord = $service->findById($firstId);

        $this->assertNotNull($firstRecord);
        $this->assertSame('Karangnangka', $firstRecord['kelurahan']);
        $this->assertStringContainsString('Banyumas', $firstRecord['kota_kabupaten']);

        Livewire::test(CreateKelurahan::class)
            ->set('data.wilayah_lookup', $firstId)
            ->assertSet('data.name', $firstRecord['kelurahan'])
            ->assertSet('data.kecamatan', $firstRecord['kecamatan'])
            ->assertSet('data.kota_kabupaten', $firstRecord['kota_kabupaten']);
    }

    public function test_can_search_and_autofill_sekolah_or_perumahan_via_osm_photon_poi(): void
    {
        Http::fake([
            'https://photon.komoot.io/api/*' => Http::response([
                'features' => [
                    [
                        'properties' => [
                            'osm_type' => 'W',
                            'osm_id' => 211665673,
                            'name' => 'SMK Kasatrian Purwokerto',
                            'street' => 'Jalan Kasatrian',
                            'district' => 'Bancarkembar',
                            'city' => 'Purwokerto',
                            'county' => 'Banyumas',
                            'countrycode' => 'ID',
                        ],
                    ],
                ],
            ]),
        ]);

        $service = app(WilayahLookupService::class);
        $results = $service->search('SMK Kasatrian Purwokerto', Kelurahan::CATEGORY_SEKOLAH);

        $this->assertArrayHasKey('poi:W211665673', $results);

        Livewire::test(CreateKelurahan::class)
            ->set('data.category', Kelurahan::CATEGORY_SEKOLAH)
            ->set('data.wilayah_lookup', 'poi:W211665673')
            ->assertSet('data.name', 'SMK Kasatrian Purwokerto')
            ->assertSet('data.kecamatan', 'Purwokerto Utara')
            ->assertSet('data.kota_kabupaten', 'Kabupaten Banyumas')
            ->fillForm([
                'code' => 'smkkstr',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(KelurahanResource::getUrl('index'));

        $this->assertDatabaseHas('kelurahans', [
            'code' => 'SMKKSTR',
            'category' => Kelurahan::CATEGORY_SEKOLAH,
            'name' => 'SMK Kasatrian Purwokerto',
            'kecamatan' => 'Purwokerto Utara',
            'kota_kabupaten' => 'Kabupaten Banyumas',
        ]);
    }

    public function test_wilayah_lookup_covers_all_indonesia_including_jakarta_bali_and_cilacap(): void
    {
        $service = app(WilayahLookupService::class);

        $grendeng = $service->search('Grendeng');
        $this->assertNotEmpty($grendeng);
        $this->assertStringContainsString('Purwokerto Utara', (string) reset($grendeng));

        $jakarta = $service->search('Menteng Jakarta');
        $this->assertNotEmpty($jakarta);
        $this->assertStringContainsString('Jakarta Pusat', (string) reset($jakarta));

        $bali = $service->search('Ubud Bali');
        $this->assertNotEmpty($bali);
        $this->assertStringContainsString('Gianyar', (string) reset($bali));

        $cilacap = $service->search('Sidakaya Cilacap');
        $this->assertNotEmpty($cilacap);
        $this->assertStringContainsString('Cilacap', (string) reset($cilacap));
    }
}
