<?php

namespace App\Filament\Resources\CustomerOverrides\Tables;

use App\Models\CustomerOverride;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CustomerOverridesTable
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
                    ->label('Username Lama')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('caller_id')
                    ->label('MAC / Caller-ID')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('display_name')
                    ->label('Nama Koreksi')
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rt')
                    ->label('RT / RW')
                    ->formatStateUsing(fn (CustomerOverride $record): string => filled($record->rt) || filled($record->rw)
                        ? sprintf('RT %s / RW %s', $record->rt ?? '-', $record->rw ?? '-')
                        : '-')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('kelurahan.code')
                    ->label('Kelurahan')
                    ->formatStateUsing(fn (CustomerOverride $record): ?string => $record->kelurahan
                        ? "{$record->kelurahan->code} — {$record->kelurahan->name}"
                        : null)
                    ->placeholder('-'),
                TextColumn::make('suggested_username')
                    ->label('Saran Username Baru')
                    ->fontFamily(FontFamily::Mono)
                    ->badge()
                    ->color('info')
                    ->copyable()
                    ->placeholder('-'),
                TextColumn::make('migrated_to_username')
                    ->label('Status Migrasi (MAC)')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, CustomerOverride $record): string => $record->migrated_at !== null
                        ? 'Migrasi → '.($state ?? '-')
                        : 'Menunggu Migrasi')
                    ->color(fn (CustomerOverride $record): string => $record->migrated_at !== null ? 'success' : 'warning')
                    ->description(fn (CustomerOverride $record): ?string => $record->migrated_at?->format('d M Y H:i'))
                    ->sortable(),
                IconColumn::make('is_verified')
                    ->label('Verifikasi')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('router_id')
                    ->label('Router POP')
                    ->relationship('router', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('kelurahan_id')
                    ->label('Kelurahan')
                    ->relationship('kelurahan', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('migrated_at')
                    ->label('Status Migrasi')
                    ->nullable()
                    ->trueLabel('Sudah Migrasi via MAC')
                    ->falseLabel('Menunggu Migrasi'),
            ])
            ->recordActions([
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
