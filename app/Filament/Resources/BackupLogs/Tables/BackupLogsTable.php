<?php

namespace App\Filament\Resources\BackupLogs\Tables;

use App\Models\BackupLog;
use App\Services\Backup\RouterBackupService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('router.area_code')
                    ->label('POP')
                    ->badge()
                    ->color('primary')
                    ->description(fn (BackupLog $record): ?string => $record->router?->name)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('file_name')
                    ->label('Nama File (.rsc)')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->placeholder('-')
                    ->description(fn (BackupLog $record): ?string => $record->gdrive_folder_path)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'queued' => 'Antre (Queue)',
                        'running' => 'Berjalan',
                        'local_saved' => 'Tersimpan Lokal',
                        'uploaded' => 'Terupload GDrive',
                        'failed' => 'Gagal',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'queued' => 'warning',
                        'running' => 'info',
                        'local_saved' => 'primary',
                        'uploaded' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('file_size_bytes')
                    ->label('Ukuran')
                    ->formatStateUsing(fn (BackupLog $record): string => $record->formattedFileSize() ?? '-')
                    ->sortable(),
                TextColumn::make('trigger_type')
                    ->label('Pemicu')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => $state === 'scheduled' ? 'Terjadwal' : 'Manual')
                    ->sortable(),
                TextColumn::make('duration_ms')
                    ->label('Durasi')
                    ->formatStateUsing(fn (?int $state): string => $state === null
                        ? '-'
                        : ($state >= 1000 ? number_format($state / 1000, 2).' dtk' : $state.' ms'))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Waktu Backup')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('error_message')
                    ->label('Catatan / Error')
                    ->limit(55)
                    ->tooltip(fn (BackupLog $record): ?string => $record->error_message)
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('router_id')
                    ->label('Router POP')
                    ->relationship('router', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'queued' => 'Antre (Queue)',
                        'running' => 'Berjalan',
                        'local_saved' => 'Tersimpan Lokal',
                        'uploaded' => 'Terupload GDrive',
                        'failed' => 'Gagal',
                    ]),
                SelectFilter::make('trigger_type')
                    ->label('Pemicu')
                    ->options([
                        'manual' => 'Manual',
                        'scheduled' => 'Terjadwal',
                    ]),
            ])
            ->recordActions([
                Action::make('download_local')
                    ->label('Download .rsc')
                    ->icon('callysta-export')
                    ->color('primary')
                    ->visible(fn (BackupLog $record): bool => filled($record->local_path) && Storage::disk('local')->exists($record->local_path))
                    ->action(function (BackupLog $record): BinaryFileResponse {
                        $fullPath = Storage::disk('local')->path((string) $record->local_path);
                        $filename = $record->file_name ?: basename($fullPath);

                        return response()->download($fullPath, $filename, [
                            'Content-Type' => 'text/plain; charset=UTF-8',
                        ]);
                    }),
                Action::make('upload_gdrive')
                    ->label('Upload GDrive')
                    ->icon('callysta-backup-cloud')
                    ->color('success')
                    ->visible(fn (BackupLog $record): bool => $record->status !== 'uploaded'
                        && filled($record->local_path)
                        && Storage::disk('local')->exists($record->local_path))
                    ->action(function (BackupLog $record, RouterBackupService $backupService): void {
                        try {
                            $updated = $backupService->uploadExistingLogToGoogleDrive($record);

                            Notification::make()
                                ->title("Berhasil upload {$updated->file_name} ke Google Drive")
                                ->body("Folder: {$updated->gdrive_folder_path}")
                                ->success()
                                ->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('Upload Google Drive Gagal')
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('open_gdrive')
                    ->label('Buka GDrive')
                    ->icon('callysta-backup-cloud')
                    ->color('info')
                    ->visible(fn (BackupLog $record): bool => filled($record->gdrive_web_url))
                    ->url(fn (BackupLog $record): ?string => $record->gdrive_web_url)
                    ->openUrlInNewTab(),
            ]);
    }
}
