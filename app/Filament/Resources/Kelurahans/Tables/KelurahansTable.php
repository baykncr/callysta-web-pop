<?php

namespace App\Filament\Resources\Kelurahans\Tables;

use App\Models\Kelurahan;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class KelurahansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->badge()
                    ->icon('callysta-kelurahan')
                    ->color('primary')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Kelurahan::categoryOptions()[$state ?? Kelurahan::CATEGORY_KELURAHAN] ?? 'Kelurahan / Desa')
                    ->color(fn (?string $state): string => match ($state) {
                        Kelurahan::CATEGORY_SEKOLAH => 'info',
                        Kelurahan::CATEGORY_KANTOR => 'warning',
                        Kelurahan::CATEGORY_PERUMAHAN => 'success',
                        Kelurahan::CATEGORY_LAINNYA => 'gray',
                        default => 'primary',
                    })
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama Wilayah / Lokasi')
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kecamatan')
                    ->label('Kecamatan')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('kota_kabupaten')
                    ->label('Kota / Kabupaten')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('routers_count')
                    ->label('Router POP')
                    ->counts('routers')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('code', 'asc')
            ->filters([
                SelectFilter::make('category')
                    ->label('Kategori Lokasi')
                    ->options(Kelurahan::categoryOptions()),
                TernaryFilter::make('is_active')
                    ->label('Status Aktif')
                    ->trueLabel('Hanya Aktif')
                    ->falseLabel('Hanya Nonaktif'),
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
