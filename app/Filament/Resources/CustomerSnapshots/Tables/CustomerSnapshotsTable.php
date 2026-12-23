<?php

namespace App\Filament\Resources\CustomerSnapshots\Tables;

use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\SyncBatch;
use App\Services\Mikrotik\CustomerOverrideService;
use App\Services\Mikrotik\PppoeUsernameParser;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class CustomerSnapshotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('router.area_code')
                    ->label('POP')
                    ->badge()
                    ->color('primary')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('pppoe_username')
                    ->label('Username PPPoE')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable()
                    ->sortable()
                    ->description(fn (CustomerSnapshot $record): ?string => ! $record->is_standard_format ? $record->parse_issue : null),
                TextColumn::make('final_name')
                    ->label('Nama Pelanggan')
                    ->weight('medium')
                    ->searchable(['final_name', 'parsed_name'])
                    ->sortable()
                    ->description(fn (CustomerSnapshot $record): ?string => $record->is_overridden ? 'Override lokal aktif' : null),
                TextColumn::make('final_rt')
                    ->label('RT / RW')
                    ->formatStateUsing(fn (CustomerSnapshot $record): string => $record->rtRwLabel() ?? '-')
                    ->placeholder('-')
                    ->badge()
                    ->color(fn (CustomerSnapshot $record): string => filled($record->final_rt) && filled($record->final_rw) ? 'gray' : 'warning')
                    ->sortable(),
                TextColumn::make('kelurahan.name')
                    ->label('Kelurahan')
                    ->formatStateUsing(fn (CustomerSnapshot $record): ?string => $record->kelurahan
                        ? "{$record->kelurahan->code} — {$record->kelurahan->name}"
                        : null)
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('remote_address')
                    ->label('IP Address')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('caller_id')
                    ->label('MAC / Caller-ID')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('profile')
                    ->label('Profil')
                    ->badge()
                    ->color('gray')
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),
                IconColumn::make('is_online')
                    ->label('Online')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('is_standard_format')
                    ->label('Format')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Standar' : 'Belum Standar')
                    ->color(fn (bool $state): string => $state ? 'success' : 'warning')
                    ->sortable(),
                TextColumn::make('suggested_username')
                    ->label('Saran Username Baru')
                    ->fontFamily(FontFamily::Mono)
                    ->badge()
                    ->color('info')
                    ->copyable()
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('uptime')
                    ->label('Uptime')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('syncBatch.period_month')
                    ->label('Periode')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('pppoe_username', 'asc')
            ->filters([
                Filter::make('period_scope')
                    ->label('Periode Sync')
                    ->form([
                        Select::make('period_month')
                            ->label('Periode (YYYY-MM)')
                            ->placeholder('Sync Terakhir Semua POP')
                            ->options(fn (): array => SyncBatch::query()
                                ->where('status', 'success')
                                ->select('period_month')
                                ->distinct()
                                ->orderByDesc('period_month')
                                ->pluck('period_month', 'period_month')
                                ->all()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $period = isset($data['period_month']) && filled($data['period_month'])
                            ? (string) $data['period_month']
                            : null;

                        $batchIds = SyncBatch::latestSuccessfulBatchIds($period);

                        if ($batchIds === []) {
                            return $query->whereRaw('1 = 0');
                        }

                        return $query->whereIn('sync_batch_id', $batchIds);
                    })
                    ->indicateUsing(function (array $data): ?string {
                        if (filled($data['period_month'] ?? null)) {
                            return 'Periode: '.$data['period_month'];
                        }

                        return null;
                    }),
                SelectFilter::make('router_id')
                    ->label('POP / Router')
                    ->relationship('router', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('kelurahan_id')
                    ->label('Kelurahan')
                    ->relationship('kelurahan', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('has_kelurahan')
                    ->label('Kelengkapan Kelurahan')
                    ->attribute('kelurahan_id')
                    ->nullable()
                    ->trueLabel('Sudah Ada Kelurahan')
                    ->falseLabel('Belum Ada Kelurahan'),
                TernaryFilter::make('is_online')
                    ->label('Status Koneksi')
                    ->trueLabel('Online')
                    ->falseLabel('Offline'),
                TernaryFilter::make('is_overridden')
                    ->label('Status Override')
                    ->trueLabel('Sudah Di-Override')
                    ->falseLabel('Belum Di-Override'),
            ])
            ->recordActions([
                Action::make('quick_override')
                    ->label('Override Cepat')
                    ->icon('callysta-override')
                    ->color(fn (CustomerSnapshot $record): string => $record->is_standard_format ? 'gray' : 'warning')
                    ->modalHeading(fn (CustomerSnapshot $record): string => "Override Cepat — {$record->pppoe_username}")
                    ->modalDescription(fn (CustomerSnapshot $record): string => 'Koreksi lokal data pelanggan ini sekaligus membuat saran username standar. '
                        .($record->caller_id ? "MAC terdeteksi: {$record->caller_id} (otomatis di-track saat migrasi)." : 'MAC belum terdeteksi (akan otomatis terisi saat pelanggan online).'))
                    ->fillForm(fn (CustomerSnapshot $record): array => [
                        'display_name' => $record->final_name,
                        'rt' => $record->final_rt,
                        'rw' => $record->final_rw,
                        'kelurahan_id' => $record->kelurahan_id,
                        'notes' => $record->customerOverride?->notes,
                        'suggested_preview' => $record->suggested_username,
                    ])
                    ->schema([
                        TextInput::make('display_name')
                            ->label('Nama Pelanggan')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::updateSuggestedPreview($get, $set)),
                        TextInput::make('rt')
                            ->label('RT (2 digit)')
                            ->placeholder('02')
                            ->maxLength(10)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::updateSuggestedPreview($get, $set)),
                        TextInput::make('rw')
                            ->label('RW (2 digit)')
                            ->placeholder('04')
                            ->maxLength(10)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::updateSuggestedPreview($get, $set)),
                        Select::make('kelurahan_id')
                            ->label('Kelurahan')
                            ->options(fn (): array => Kelurahan::query()
                                ->where('is_active', true)
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Kelurahan $k): array => [$k->id => "{$k->code} — {$k->name}"])
                                ->all())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::updateSuggestedPreview($get, $set)),
                        TextInput::make('suggested_preview')
                            ->label('Saran Username Standar (Otomatis)')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Lengkapi Nama, RT, RW, dan Kelurahan untuk melihat saran'),
                        Textarea::make('notes')
                            ->label('Catatan Admin / Teknisi')
                            ->rows(2),
                    ])
                    ->modalSubmitActionLabel('Simpan Override')
                    ->action(function (CustomerSnapshot $record, array $data, CustomerOverrideService $overrideService): void {
                        $override = $overrideService->applyQuickOverride($record, $data, Auth::id());

                        $suggestionNote = $override->suggested_username
                            ? " Saran username baru: {$override->suggested_username}"
                            : '';

                        Notification::make()
                            ->title("Override tersimpan untuk {$record->pppoe_username}")
                            ->body("Data lokal diperbarui ({$override->display_name}).{$suggestionNote}")
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_assign_location')
                        ->label('Set Kelurahan / RT-RW Massal')
                        ->icon('callysta-kelurahan')
                        ->color('primary')
                        ->modalHeading('Set Kelurahan / RT-RW Massal')
                        ->modalDescription('Cocok untuk 1 MikroTik berisi beberapa desa/kelurahan. Nama masing-masing pelanggan tetap dipertahankan, MAC tetap di-track, dan saran username otomatis dibuat.')
                        ->schema([
                            Select::make('kelurahan_id')
                                ->label('Kelurahan Tujuan')
                                ->options(fn (): array => Kelurahan::query()
                                    ->where('is_active', true)
                                    ->orderBy('code')
                                    ->get()
                                    ->mapWithKeys(fn (Kelurahan $k): array => [$k->id => "{$k->code} — {$k->name}"])
                                    ->all())
                                ->searchable()
                                ->required(),
                            TextInput::make('rt')
                                ->label('RT (opsional, kosongkan jika berbeda-beda)')
                                ->placeholder('02')
                                ->maxLength(10),
                            TextInput::make('rw')
                                ->label('RW (opsional, kosongkan jika berbeda-beda)')
                                ->placeholder('04')
                                ->maxLength(10),
                        ])
                        ->modalSubmitActionLabel('Terapkan ke Pelanggan Terpilih')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records, array $data, CustomerOverrideService $overrideService): void {
                            $updated = 0;

                            foreach ($records as $snapshot) {
                                if (! $snapshot instanceof CustomerSnapshot) {
                                    continue;
                                }

                                $overrideService->applyQuickOverride($snapshot, [
                                    'display_name' => $snapshot->final_name ?: $snapshot->pppoe_username,
                                    'rt' => filled($data['rt'] ?? null) ? $data['rt'] : $snapshot->final_rt,
                                    'rw' => filled($data['rw'] ?? null) ? $data['rw'] : $snapshot->final_rw,
                                    'kelurahan_id' => (int) $data['kelurahan_id'],
                                    'notes' => $snapshot->customerOverride?->notes,
                                ], Auth::id());

                                $updated++;
                            }

                            Notification::make()
                                ->title("{$updated} pelanggan berhasil diperbarui kelurahannya")
                                ->body('Data override & saran username baru otomatis tersimpan.')
                                ->success()
                                ->send();
                        }),
                ]),
            ]);
    }

    /**
     * Recompute the live preview of the standard suggested username inside the Quick Override modal.
     */
    private static function updateSuggestedPreview(Get $get, Set $set): void
    {
        $kelurahanId = $get('kelurahan_id');
        $kelurahanCode = filled($kelurahanId)
            ? Kelurahan::query()->whereKey($kelurahanId)->value('code')
            : null;

        $parser = PppoeUsernameParser::fromDatabase();
        $suggested = $parser->generateSuggestedUsername(
            is_string($get('display_name')) ? $get('display_name') : null,
            is_string($get('rt')) ? $get('rt') : null,
            is_string($get('rw')) ? $get('rw') : null,
            is_string($kelurahanCode) ? $kelurahanCode : null,
        );

        $set('suggested_preview', $suggested);
    }
}
