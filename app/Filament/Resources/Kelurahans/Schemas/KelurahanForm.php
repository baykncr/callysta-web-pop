<?php

namespace App\Filament\Resources\Kelurahans\Schemas;

use App\Models\Kelurahan;
use App\Services\WilayahLookupService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class KelurahanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Wilayah / Lokasi')
                    ->icon('callysta-map-area')
                    ->iconColor('primary')
                    ->description('Mendukung Kelurahan/Desa, Sekolah/Kampus, Kantor/Instansi, Perumahan, maupun Area Khusus untuk parser PPPoE & filter export.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        ToggleButtons::make('category')
                            ->label('Kategori Lokasi')
                            ->options(Kelurahan::categoryOptions())
                            ->default(Kelurahan::CATEGORY_KELURAHAN)
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('wilayah_lookup', null);
                            })
                            ->columnSpanFull(),
                        Select::make('wilayah_lookup')
                            ->label(fn (Get $get): string => match ($get('category') ?? Kelurahan::CATEGORY_KELURAHAN) {
                                Kelurahan::CATEGORY_SEKOLAH => 'Cari Sekolah / Kampus Otomatis (OpenStreetMap)',
                                Kelurahan::CATEGORY_KANTOR => 'Cari Kantor / Instansi Otomatis (OpenStreetMap)',
                                Kelurahan::CATEGORY_PERUMAHAN => 'Cari Perumahan / Cluster Otomatis (OpenStreetMap)',
                                Kelurahan::CATEGORY_LAINNYA => 'Cari Lokasi / Tempat Otomatis (OpenStreetMap)',
                                default => 'Cari Wilayah Otomatis (Desa / Kelurahan)',
                            })
                            ->placeholder(fn (Get $get): string => match ($get('category') ?? Kelurahan::CATEGORY_KELURAHAN) {
                                Kelurahan::CATEGORY_SEKOLAH => 'Ketik nama sekolah/kampus, misal: SMK N 2 Cilacap, Unsoed, SMAN 1...',
                                Kelurahan::CATEGORY_KANTOR => 'Ketik nama kantor/instansi, misal: Kantor Kecamatan Baturraden, RS Margono...',
                                Kelurahan::CATEGORY_PERUMAHAN => 'Ketik nama perumahan, misal: Griya Satria, Sapphire, Bukit Kalibagor...',
                                Kelurahan::CATEGORY_LAINNYA => 'Ketik nama lokasi / tempat di seluruh Indonesia...',
                                default => 'Ketik nama kelurahan/desa atau kecamatan se-Indonesia, misal: Grendeng, Cilacap, Menteng Jakarta...',
                            })
                            ->helperText(fn (Get $get): string => ($get('category') ?? Kelurahan::CATEGORY_KELURAHAN) === Kelurahan::CATEGORY_KELURAHAN
                                ? 'Data resmi Kemendagri seluruh Indonesia (38 provinsi · 83.762 desa/kelurahan, offline & instan). Memilih hasil otomatis mengisi Nama, Kecamatan, dan Kabupaten.'
                                : 'Pencarian langsung OpenStreetMap seluruh Indonesia (prioritas sekitar Purwokerto/Banyumas). Memilih hasil otomatis mengisi Nama Lokasi, Kecamatan, Kabupaten, & Alamat.')
                            ->searchable()
                            ->searchDebounce(350)
                            ->searchingMessage('Mencari lokasi...')
                            ->noSearchResultsMessage('Lokasi tidak ditemukan — coba kata kunci lain atau ketik manual di kolom bawah.')
                            ->getSearchResultsUsing(fn (string $search, Get $get, WilayahLookupService $service): array => $service->search(
                                $search,
                                (string) ($get('category') ?? Kelurahan::CATEGORY_KELURAHAN),
                            ))
                            ->getOptionLabelUsing(fn (?string $value, WilayahLookupService $service): ?string => filled($value) ? $service->labelFor($value) : null)
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set, WilayahLookupService $service): void {
                                if (blank($state)) {
                                    return;
                                }

                                $record = $service->findById((string) $state);
                                if ($record === null) {
                                    return;
                                }

                                $set('name', $record['name']);
                                $set('kecamatan', $record['kecamatan']);
                                $set('kota_kabupaten', $record['kota_kabupaten']);

                                if (filled($record['address'] ?? null) && blank($get('notes'))) {
                                    $set('notes', $record['address']);
                                }
                            })
                            ->columnSpanFull(),
                        TextInput::make('code')
                            ->label('Kode Wilayah / Lokasi')
                            ->required()
                            ->maxLength(20)
                            ->alphaNum()
                            ->unique(ignoreRecord: true)
                            ->autocomplete(false)
                            ->placeholder(fn (Get $get): string => match ($get('category')) {
                                Kelurahan::CATEGORY_SEKOLAH => 'Contoh: KSTR',
                                Kelurahan::CATEGORY_KANTOR => 'Contoh: KTR1',
                                Kelurahan::CATEGORY_PERUMAHAN => 'Contoh: GRYS',
                                default => 'Contoh: KRNK',
                            })
                            ->helperText('Otomatis disimpan huruf kapital. Dipakai sebagai akhiran username PPPoE atau pengelompokan POP.')
                            ->extraInputAttributes(['style' => 'text-transform: uppercase']),
                        TextInput::make('name')
                            ->label(fn (Get $get): string => match ($get('category')) {
                                Kelurahan::CATEGORY_SEKOLAH => 'Nama Sekolah / Kampus',
                                Kelurahan::CATEGORY_KANTOR => 'Nama Kantor / Instansi',
                                Kelurahan::CATEGORY_PERUMAHAN => 'Nama Perumahan / Cluster',
                                Kelurahan::CATEGORY_LAINNYA => 'Nama Area / Lokasi',
                                default => 'Nama Kelurahan / Desa',
                            })
                            ->required()
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->placeholder(fn (Get $get): string => match ($get('category')) {
                                Kelurahan::CATEGORY_SEKOLAH => 'Otomatis terisi dari pencarian atau ketik manual',
                                Kelurahan::CATEGORY_KANTOR => 'Otomatis terisi dari pencarian atau ketik manual',
                                Kelurahan::CATEGORY_PERUMAHAN => 'Otomatis terisi dari pencarian atau ketik manual',
                                Kelurahan::CATEGORY_LAINNYA => 'Otomatis terisi dari pencarian atau ketik manual',
                                default => 'Otomatis terisi dari pencarian atau ketik manual',
                            }),
                        TextInput::make('kecamatan')
                            ->label('Kecamatan')
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->placeholder('Otomatis terisi saat pilih wilayah/lokasi'),
                        TextInput::make('kota_kabupaten')
                            ->label('Kota / Kabupaten')
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->placeholder('Otomatis terisi saat pilih wilayah/lokasi'),
                        Toggle::make('is_active')
                            ->label('Status Aktif')
                            ->default(true)
                            ->helperText('Lokasi aktif muncul di parser, filter export, dan pilihan override.')
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('Catatan / Alamat Detail')
                            ->placeholder('Otomatis terisi alamat jalan (jika ada) atau isi catatan/kontak PIC.')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
