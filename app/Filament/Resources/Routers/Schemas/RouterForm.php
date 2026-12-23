<?php

namespace App\Filament\Resources\Routers\Schemas;

use App\Models\Kelurahan;
use App\Models\Router;
use App\Services\Mikrotik\MikrotikSetupScriptGenerator;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Schemas\Schema;

class RouterForm
{
    public static function configure(Schema $schema): Schema
    {
        $isPop = static fn (Get $get): bool => ($get('router_type') ?? Router::TYPE_POP_PPPOE) === Router::TYPE_POP_PPPOE;
        $isBackupOnly = static fn (Get $get): bool => in_array(
            $get('router_type') ?? Router::TYPE_POP_PPPOE,
            [Router::TYPE_CORPORATE_BACKUP, Router::TYPE_SCHOOL_BACKUP],
            true,
        );
        $isSchool = static fn (Get $get): bool => ($get('router_type') ?? Router::TYPE_POP_PPPOE) === Router::TYPE_SCHOOL_BACKUP;

        return $schema
            ->components([
                Section::make('Identitas Router & Tipe Layanan')
                    ->icon('callysta-pop-identity')
                    ->iconColor('primary')
                    ->description('Pilih POP PPPoE untuk sinkronisasi pelanggan + backup, atau Korporat / Sekolah untuk backup .rsc rutin tanpa PPPoE.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        ToggleButtons::make('router_type')
                            ->label('Tipe Perangkat')
                            ->options(Router::typeOptions())
                            ->colors([
                                Router::TYPE_POP_PPPOE => 'primary',
                                Router::TYPE_CORPORATE_BACKUP => 'info',
                                Router::TYPE_SCHOOL_BACKUP => 'success',
                            ])
                            ->default(Router::TYPE_POP_PPPOE)
                            ->inline()
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label(fn (Get $get): string => match ($get('router_type')) {
                                Router::TYPE_CORPORATE_BACKUP => 'Nama Pelanggan Korporat',
                                Router::TYPE_SCHOOL_BACKUP => 'Nama Sekolah / Kampus',
                                default => 'Nama POP / Router',
                            })
                            ->required()
                            ->maxLength(100)
                            ->live(onBlur: true)
                            ->placeholder(fn (Get $get): string => match ($get('router_type')) {
                                Router::TYPE_CORPORATE_BACKUP => 'Contoh: RSUD Banyumas atau PT Maju Jaya',
                                Router::TYPE_SCHOOL_BACKUP => 'Contoh: SMK Kesatriaan atau SMAN 1 Purwokerto',
                                default => 'Contoh: POP Karangtengah (RB5009)',
                            })
                            ->helperText(function (Get $get) use ($isBackupOnly, $isSchool): ?string {
                                if (! $isBackupOnly($get)) {
                                    return null;
                                }

                                $type = (string) ($get('router_type') ?? Router::TYPE_CORPORATE_BACKUP);
                                $defaultName = $isSchool($get) ? 'NamaSekolah' : 'NamaPelanggan';
                                $preview = new Router([
                                    'router_type' => $type,
                                    'name' => (string) ($get('name') ?: $defaultName),
                                    'area_code' => (string) ($get('area_code') ?: ($isSchool($get) ? 'SCH' : 'CORP')),
                                ]);
                                $now = now();

                                return 'Target backup: '.$preview->backupSubFolderPath($now).'/'.$preview->backupFileName($now);
                            }),
                        TextInput::make('area_code')
                            ->label(fn (Get $get): string => match ($get('router_type')) {
                                Router::TYPE_CORPORATE_BACKUP => 'Kode Unik Korporat',
                                Router::TYPE_SCHOOL_BACKUP => 'Kode Unik Sekolah',
                                default => 'Kode Area / POP',
                            })
                            ->required()
                            ->maxLength(30)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->live(onBlur: true)
                            ->placeholder(fn (Get $get): string => match ($get('router_type')) {
                                Router::TYPE_CORPORATE_BACKUP => 'Contoh: CORP-RSUD',
                                Router::TYPE_SCHOOL_BACKUP => 'Contoh: SCH-SMK1 atau SCH-KSTR',
                                default => 'Contoh: KTG atau POP-KTG',
                            })
                            ->helperText(fn (Get $get): string => $isBackupOnly($get)
                                ? 'Otomatis huruf kapital. Dipakai sebagai identitas unik di log & CLI.'
                                : 'Otomatis huruf kapital. Dipakai sebagai prefix file backup: KODE_YYYY-MM-DD.rsc.')
                            ->extraInputAttributes(['style' => 'text-transform: uppercase']),
                        Select::make('default_kelurahan_id')
                            ->label('Kelurahan / Lokasi Default')
                            ->relationship('defaultKelurahan', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Kelurahan $record): string => "{$record->code} — {$record->name}")
                            ->searchable(['code', 'name'])
                            ->preload()
                            ->nullable()
                            ->visible($isPop)
                            ->helperText('Dipakai sebagai fallback bila username PPPoE pelanggan belum mencantumkan kode lokasi.'),
                        TextInput::make('host')
                            ->label('Host / IP MikroTik')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Contoh: 103.x.x.x atau router.callysta.net'),
                        Toggle::make('is_active')
                            ->label('Status Router Aktif')
                            ->default(true)
                            ->helperText(fn (Get $get): string => $isBackupOnly($get)
                                ? 'Hanya router aktif yang ikut jadwal auto-backup otomatis.'
                                : 'Hanya POP aktif yang ikut proses sinkronisasi & backup massal.'),
                    ]),

                Section::make('Jadwal Auto-Backup Rutin (.rsc)')
                    ->icon('callysta-backup-cloud')
                    ->iconColor('primary')
                    ->description('Atur frekuensi auto-backup per router: Harian, Mingguan (pilih hari), atau Bulanan (pilih tanggal 1–28).')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('auto_backup_enabled')
                            ->label('Aktifkan Auto-Backup (.rsc)')
                            ->default(true)
                            ->live()
                            ->helperText('Ikut jadwal otomatis backup /export show-sensitive ke lokal & Google Drive.')
                            ->columnSpanFull(),
                        Select::make('backup_frequency')
                            ->label('Frekuensi Backup')
                            ->options(Router::frequencyOptions())
                            ->default(Router::FREQ_DAILY)
                            ->required(fn (Get $get): bool => (bool) $get('auto_backup_enabled'))
                            ->visible(fn (Get $get): bool => (bool) $get('auto_backup_enabled'))
                            ->live(),
                        Select::make('backup_day_of_week')
                            ->label('Hari Backup (Mingguan)')
                            ->options(Router::dayOfWeekOptions())
                            ->default(7)
                            ->required(fn (Get $get): bool => (bool) $get('auto_backup_enabled') && $get('backup_frequency') === Router::FREQ_WEEKLY)
                            ->visible(fn (Get $get): bool => (bool) $get('auto_backup_enabled') && $get('backup_frequency') === Router::FREQ_WEEKLY),
                        Select::make('backup_day_of_month')
                            ->label('Tanggal Backup (Bulanan)')
                            ->options(Router::dayOfMonthOptions())
                            ->default(1)
                            ->required(fn (Get $get): bool => (bool) $get('auto_backup_enabled') && $get('backup_frequency') === Router::FREQ_MONTHLY)
                            ->visible(fn (Get $get): bool => (bool) $get('auto_backup_enabled') && $get('backup_frequency') === Router::FREQ_MONTHLY),
                    ]),

                Section::make('Koneksi REST API (RouterOS v7 www-ssl)')
                    ->icon('callysta-rest-api')
                    ->iconColor('info')
                    ->description('Gunakan user MikroTik dengan policy: read,api,rest-api untuk menarik /rest/ppp/active dan /rest/ppp/secret.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible($isPop)
                    ->schema([
                        TextInput::make('rest_port')
                            ->label('Port REST API (www-ssl)')
                            ->numeric()
                            ->required($isPop)
                            ->default(1414)
                            ->minValue(1)
                            ->maxValue(65535)
                            ->live(onBlur: true),
                        Toggle::make('rest_use_ssl')
                            ->label('Koneksi HTTPS (www-ssl)')
                            ->default(true)
                            ->inline(false),
                        TextInput::make('rest_username')
                            ->label('Username REST API')
                            ->required($isPop)
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->helperText('Disimpan terenkripsi di database.'),
                        TextInput::make('rest_password')
                            ->label('Password REST API')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && $isPop($get))
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->maxLength(255)
                            ->autocomplete('new-password')
                            ->helperText(fn (string $operation): string => $operation === 'edit'
                                ? 'Kosongkan jika tidak ingin mengubah password (tersimpan terenkripsi).'
                                : 'Disimpan terenkripsi di database.'),
                        Toggle::make('rest_verify_ssl')
                            ->label('Validasi Sertifikat SSL')
                            ->default(false)
                            ->helperText('Nonaktifkan jika RouterOS menggunakan self-signed certificate.')
                            ->columnSpanFull(),
                    ]),

                Section::make('Koneksi SSH Backup (.rsc show-sensitive)')
                    ->icon('callysta-ssh-terminal')
                    ->iconColor('success')
                    ->description('Gunakan user MikroTik dengan policy: read,sensitive,ssh untuk streaming /export show-sensitive tanpa menulis ke flash.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('ssh_port')
                            ->label('Port SSH')
                            ->numeric()
                            ->required()
                            ->default(1010)
                            ->minValue(1)
                            ->maxValue(65535)
                            ->live(onBlur: true),
                        TextInput::make('ssh_username')
                            ->label('Username SSH')
                            ->required($isBackupOnly)
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->helperText(fn (Get $get): string => $isBackupOnly($get)
                                ? 'Wajib diisi untuk backup rutin router ini. Disimpan terenkripsi.'
                                : 'Opsional bila auto-backup belum diaktifkan. Disimpan terenkripsi.'),
                        TextInput::make('ssh_password')
                            ->label('Password SSH')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && $isBackupOnly($get))
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->maxLength(255)
                            ->autocomplete('new-password')
                            ->helperText(fn (string $operation): string => $operation === 'edit'
                                ? 'Kosongkan jika tidak ingin mengubah password SSH.'
                                : 'Disimpan terenkripsi di database.')
                            ->columnSpanFull(),
                    ]),

                Section::make('Generator Script CLI MikroTik (Siap Copy-Paste ke WinBox)')
                    ->icon('callysta-ssh-terminal')
                    ->iconColor('primary')
                    ->description('Otomatis menyesuaikan tipe perangkat, port REST API/SSH, dan IP publik Anda. Tinggal copy-paste ke New Terminal WinBox saat setup POP / Korporat / Sekolah baru.')
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('cli_allowed_ip')
                            ->label('IP Publik Laptop / Server (Available From)')
                            ->default(fn (): string => app(MikrotikSetupScriptGenerator::class)->detectPublicIp() ?? '')
                            ->placeholder('Contoh: 203.0.113.10 (kosongkan jika tanpa pembatasan IP)')
                            ->helperText('Otomatis mendeteksi IP publik Anda. Nilai ini hanya untuk generate script CLI (tidak mengubah database).')
                            ->dehydrated(false)
                            ->live(onBlur: true),
                        SchemaView::make('filament.modals.mikrotik-cli-script')
                            ->viewData(function (Get $get): array {
                                $draft = new Router([
                                    'router_type' => (string) ($get('router_type') ?? Router::TYPE_POP_PPPOE),
                                    'name' => (string) ($get('name') ?? 'POP Baru'),
                                    'area_code' => (string) ($get('area_code') ?? 'POP'),
                                    'rest_port' => (int) ($get('rest_port') ?: 1414),
                                    'ssh_port' => (int) ($get('ssh_port') ?: 1010),
                                    'rest_username' => (string) ($get('rest_username') ?? ''),
                                    'ssh_username' => (string) ($get('ssh_username') ?? ''),
                                ]);

                                return [
                                    'script' => app(MikrotikSetupScriptGenerator::class)->generateForRouter(
                                        $draft,
                                        is_string($get('cli_allowed_ip')) ? $get('cli_allowed_ip') : null,
                                        true,
                                    ),
                                ];
                            }),
                    ]),

                Section::make('Catatan Operasional')
                    ->icon('callysta-notes')
                    ->iconColor('gray')
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
