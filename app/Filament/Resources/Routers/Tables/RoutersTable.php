<?php

namespace App\Filament\Resources\Routers\Tables;

use App\Models\Router;
use App\Services\Backup\MikrotikSshClient;
use App\Services\Backup\RouterBackupService;
use App\Services\Mikrotik\MikrotikRestClient;
use App\Services\Mikrotik\MikrotikSetupScriptGenerator;
use App\Services\Mikrotik\MikrotikSyncService;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Throwable;

class RoutersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('area_code')
                    ->label('Kode')
                    ->badge()
                    ->icon('callysta-pop-identity')
                    ->color(fn (Router $record): string => match ($record->router_type) {
                        Router::TYPE_CORPORATE_BACKUP => 'info',
                        Router::TYPE_SCHOOL_BACKUP => 'success',
                        default => 'primary',
                    })
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama Router / Pelanggan')
                    ->weight('medium')
                    ->description(fn (Router $record): string => $record->host)
                    ->searchable(['name', 'host'])
                    ->sortable(),
                TextColumn::make('router_type')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Router::TYPE_CORPORATE_BACKUP => 'Korporat',
                        Router::TYPE_SCHOOL_BACKUP => 'Sekolah',
                        default => 'POP PPPoE',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Router::TYPE_CORPORATE_BACKUP => 'info',
                        Router::TYPE_SCHOOL_BACKUP => 'success',
                        default => 'primary',
                    })
                    ->sortable(),
                TextColumn::make('backup_frequency')
                    ->label('Jadwal Backup')
                    ->badge()
                    ->formatStateUsing(fn (Router $record): string => $record->backupScheduleLabel())
                    ->color(fn (Router $record): string => $record->auto_backup_enabled ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('rest_port')
                    ->label('REST API')
                    ->formatStateUsing(fn (Router $record): string => $record->isBackupOnly()
                        ? 'Backup-Only'
                        : (($record->rest_use_ssl ? 'HTTPS' : 'HTTP').' :'.$record->rest_port))
                    ->badge()
                    ->icon(fn (Router $record): ?string => $record->isBackupOnly() ? null : 'callysta-rest-api')
                    ->color(fn (Router $record): string => $record->isBackupOnly() ? 'gray' : 'info')
                    ->toggleable(),
                TextColumn::make('ssh_port')
                    ->label('SSH Backup')
                    ->formatStateUsing(fn (Router $record): string => ':'.$record->ssh_port.($record->hasSshCredentials() ? ' (Siap)' : ' (Belum diisi)'))
                    ->badge()
                    ->icon('callysta-ssh-terminal')
                    ->color(fn (Router $record): string => $record->hasSshCredentials() ? 'success' : 'warning'),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('last_synced_at')
                    ->label('Sync Terakhir')
                    ->since()
                    ->placeholder(fn (Router $record): string => $record->isBackupOnly() ? '—' : 'Belum pernah')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('last_backed_up_at')
                    ->label('Backup Terakhir')
                    ->since()
                    ->placeholder('Belum pernah')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('area_code', 'asc')
            ->filters([
                SelectFilter::make('router_type')
                    ->label('Tipe Perangkat')
                    ->options(Router::typeOptions()),
                SelectFilter::make('backup_frequency')
                    ->label('Frekuensi Backup')
                    ->options(Router::frequencyOptions()),
                TernaryFilter::make('is_active')
                    ->label('Status Aktif')
                    ->trueLabel('Hanya Aktif')
                    ->falseLabel('Hanya Nonaktif'),
                TernaryFilter::make('auto_backup_enabled')
                    ->label('Auto-Backup')
                    ->trueLabel('Aktif')
                    ->falseLabel('Nonaktif'),
            ])
            ->recordActions([
                Action::make('test_connection')
                    ->label('Test API')
                    ->icon('callysta-rest-api')
                    ->color('info')
                    ->visible(fn (Router $record): bool => $record->isPopPppoe())
                    ->action(function (Router $record, MikrotikRestClient $client): void {
                        try {
                            $info = $client->testConnection($record);
                            $meta = array_filter([
                                $info['board_name'] ?? null,
                                isset($info['version']) ? 'ROS '.$info['version'] : null,
                                isset($info['uptime']) ? 'Uptime '.$info['uptime'] : null,
                            ]);

                            Notification::make()
                                ->title("Koneksi Berhasil: {$info['identity']}")
                                ->body($meta !== [] ? implode(' · ', $meta) : 'RouterOS REST API merespons normal.')
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title("Koneksi Gagal ({$record->area_code})")
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('sync_pppoe')
                    ->label('Sync PPPoE')
                    ->icon('callysta-sync')
                    ->color('success')
                    ->visible(fn (Router $record): bool => $record->isPopPppoe())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Router $record): string => "Sync PPPoE — {$record->name}")
                    ->modalDescription('Tarik data terbaru /rest/ppp/secret & /rest/ppp/active dari MikroTik, jalankan parser penamaan, dan deteksi migrasi MAC (caller-id).')
                    ->modalSubmitActionLabel('Mulai Sync')
                    ->action(function (Router $record, MikrotikSyncService $syncService): void {
                        try {
                            $result = $syncService->syncRouter($record, Auth::id(), 'manual');
                            $batch = $result->batch;
                            $migrationNote = $result->migratedOverridesCount > 0
                                ? " · {$result->migratedOverridesCount} migrasi MAC terdeteksi"
                                : '';

                            Notification::make()
                                ->title("Sync {$record->area_code} Berhasil ({$batch->standardComplianceRate()}% Standar)")
                                ->body(
                                    "Total: {$batch->total_secrets} secret · Online: {$batch->total_active} · "
                                    ."Standar: {$batch->total_standard} · Belum Standar: {$batch->total_non_standard}{$migrationNote}"
                                )
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title("Sync {$record->area_code} Gagal")
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('script_cli')
                    ->label('Script CLI')
                    ->icon('callysta-ssh-terminal')
                    ->color('gray')
                    ->modalHeading(fn (Router $record): string => "Script CLI MikroTik — {$record->name}")
                    ->modalDescription('Otomatis digenerate sesuai tipe router, port, dan IP publik Anda. Tinggal copy-paste ke New Terminal WinBox.')
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->schema(fn (Router $record): array => [
                        TextInput::make('allowed_ip')
                            ->label('IP Publik yang Diizinkan (Available From)')
                            ->default(fn (): string => app(MikrotikSetupScriptGenerator::class)->detectPublicIp() ?? '')
                            ->placeholder('Contoh: 203.0.113.10 (kosongkan jika tanpa pembatasan IP)')
                            ->helperText('Otomatis mendeteksi IP publik Anda. Bisa diisi beberapa IP dipisah koma, misal: 203.0.113.10, 10.10.60.24/29')
                            ->live(onBlur: true),
                        Toggle::make('include_user_step')
                            ->label('Sertakan command buat user khusus read-only (selain admin)')
                            ->default(true)
                            ->live(),
                        SchemaView::make('filament.modals.mikrotik-cli-script')
                            ->viewData(fn (Get $get): array => [
                                'script' => app(MikrotikSetupScriptGenerator::class)->generateForRouter(
                                    $record,
                                    is_string($get('allowed_ip')) ? $get('allowed_ip') : null,
                                    (bool) ($get('include_user_step') ?? true),
                                ),
                            ]),
                    ]),
                Action::make('test_ssh')
                    ->label('Test SSH')
                    ->icon('callysta-ssh-terminal')
                    ->color('gray')
                    ->action(function (Router $record, MikrotikSshClient $sshClient): void {
                        try {
                            $identity = $sshClient->testConnection($record);

                            Notification::make()
                                ->title("SSH Terhubung: {$identity}")
                                ->body("Koneksi SSH ke {$record->host}:{$record->ssh_port} berhasil dan siap backup .rsc.")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title("SSH Gagal Konek ({$record->area_code})")
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('backup_rsc')
                    ->label('Backup .rsc')
                    ->icon('callysta-backup-cloud')
                    ->color('primary')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Router $record): string => "Backup Konfigurasi (.rsc) — {$record->name}")
                    ->modalDescription(function (Router $record): string {
                        $now = now();
                        $target = $record->backupSubFolderPath($now).'/'.$record->backupFileName($now);

                        return "Streaming /export show-sensitive via SSH (0 tulis ke flash MikroTik) langsung sekarang. Target: {$target}";
                    })
                    ->modalSubmitActionLabel('Mulai Backup')
                    ->action(function (Router $record, RouterBackupService $backupService): void {
                        if (! $record->hasSshCredentials()) {
                            Notification::make()
                                ->title("Kredensial SSH {$record->area_code} belum diisi")
                                ->body('Edit Router ini dan isi Username & Password SSH (policy read,sensitive,ssh) terlebih dahulu.')
                                ->warning()
                                ->send();

                            return;
                        }

                        try {
                            $log = $backupService->runBackupNow($record, Auth::id(), 'manual');
                            $statusLabel = $log->status === 'uploaded'
                                ? "Tersinkron ke Drive ({$log->gdrive_folder_path})"
                                : 'Tersimpan lokal'.($log->error_message ? " · {$log->error_message}" : '');

                            Notification::make()
                                ->title("Backup {$record->area_code} Selesai ({$log->formattedFileSize()})")
                                ->body("File: {$log->file_name} · {$statusLabel}")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title("Backup {$record->area_code} Gagal")
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
