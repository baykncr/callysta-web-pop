<?php

namespace App\Filament\Resources\SyncBatches\Tables;

use App\Models\SyncBatch;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SyncBatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('period_month')
                    ->label('Periode')
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('router.area_code')
                    ->label('POP')
                    ->badge()
                    ->color('primary')
                    ->description(fn (SyncBatch $record): ?string => $record->router?->name)
                    ->sortable()
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'success' => 'Berhasil',
                        'running' => 'Berjalan',
                        'failed' => 'Gagal',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'running' => 'info',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('total_secrets')
                    ->label('Secret')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('total_active')
                    ->label('Online')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('total_standard')
                    ->label('Standar')
                    ->numeric()
                    ->color('success')
                    ->sortable(),
                TextColumn::make('total_non_standard')
                    ->label('Belum Standar')
                    ->numeric()
                    ->color('warning')
                    ->sortable(),
                TextColumn::make('compliance')
                    ->label('Kepatuhan')
                    ->state(fn (SyncBatch $record): string => number_format($record->standardComplianceRate(), 1).'%')
                    ->badge()
                    ->color(function (SyncBatch $record): string {
                        $rate = $record->standardComplianceRate();
                        if ($rate >= 85.0) {
                            return 'success';
                        }
                        if ($rate >= 50.0) {
                            return 'warning';
                        }

                        return 'danger';
                    }),
                TextColumn::make('source')
                    ->label('Sumber')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (string $state): string => $state === 'scheduled' ? 'Terjadwal' : 'Manual')
                    ->toggleable(),
                TextColumn::make('duration_ms')
                    ->label('Durasi')
                    ->formatStateUsing(fn (?int $state): string => $state === null
                        ? '-'
                        : ($state >= 1000 ? number_format($state / 1000, 2).' dtk' : $state.' ms'))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Waktu Sync')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('error_message')
                    ->label('Pesan Error')
                    ->limit(60)
                    ->tooltip(fn (SyncBatch $record): ?string => $record->error_message)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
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
                        'success' => 'Berhasil',
                        'failed' => 'Gagal',
                        'running' => 'Berjalan',
                    ]),
                SelectFilter::make('period_month')
                    ->label('Periode')
                    ->options(fn (): array => SyncBatch::query()
                        ->select('period_month')
                        ->distinct()
                        ->orderByDesc('period_month')
                        ->pluck('period_month', 'period_month')
                        ->all()),
            ]);
    }
}
