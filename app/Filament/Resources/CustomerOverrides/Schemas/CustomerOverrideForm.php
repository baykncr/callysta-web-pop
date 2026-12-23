<?php

namespace App\Filament\Resources\CustomerOverrides\Schemas;

use App\Models\Kelurahan;
use App\Models\Router;
use App\Services\Mikrotik\PppoeUsernameParser;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CustomerOverrideForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas Pelanggan di MikroTik')
                    ->icon('callysta-override')
                    ->iconColor('warning')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('router_id')
                            ->label('Router POP')
                            ->relationship('router', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Router $record): string => "{$record->area_code} — {$record->name}")
                            ->searchable(['area_code', 'name'])
                            ->preload()
                            ->required(),
                        TextInput::make('pppoe_username')
                            ->label('Username PPPoE (Lama)')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('caller_id')
                            ->label('MAC / Caller-ID')
                            ->maxLength(64)
                            ->placeholder('Contoh: AA:BB:CC:DD:EE:FF')
                            ->helperText('Dipakai otomatis untuk mendeteksi migrasi saat teknisi mengganti username di MikroTik.'),
                        Toggle::make('is_verified')
                            ->label('Terverifikasi Admin')
                            ->default(true)
                            ->inline(false),
                    ]),

                Section::make('Koreksi Data & Saran Username Baru')
                    ->icon('callysta-map-area')
                    ->iconColor('primary')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('display_name')
                            ->label('Nama Pelanggan (Koreksi)')
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::recalculateSuggestion($get, $set)),
                        Select::make('kelurahan_id')
                            ->label('Kelurahan')
                            ->relationship('kelurahan', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Kelurahan $record): string => "{$record->code} — {$record->name}")
                            ->searchable(['code', 'name'])
                            ->preload()
                            ->nullable()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::recalculateSuggestion($get, $set)),
                        TextInput::make('rt')
                            ->label('RT (2 digit)')
                            ->maxLength(10)
                            ->placeholder('02')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::recalculateSuggestion($get, $set)),
                        TextInput::make('rw')
                            ->label('RW (2 digit)')
                            ->maxLength(10)
                            ->placeholder('04')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set): mixed => self::recalculateSuggestion($get, $set)),
                        TextInput::make('suggested_username')
                            ->label('Saran Username Standar')
                            ->maxLength(150)
                            ->placeholder('Otomatis terbentuk dari Nama + RT/RW + Kode Kelurahan')
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function recalculateSuggestion(Get $get, Set $set): void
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

        if ($suggested !== null) {
            $set('suggested_username', $suggested);
        }
    }
}
