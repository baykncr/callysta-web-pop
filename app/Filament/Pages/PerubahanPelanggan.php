<?php

namespace App\Filament\Pages;

use App\Models\Kelurahan;
use App\Models\Router;
use App\Services\Analytics\MonthlyCustomerDiffService;
use App\Services\Notifications\TelegramNotifierService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Throwable;
use UnitEnum;

class PerubahanPelanggan extends Page
{
    protected string $view = 'filament.pages.perubahan-pelanggan';

    protected static string|BackedEnum|null $navigationIcon = 'callysta-diff';

    protected static string|UnitEnum|null $navigationGroup = 'Operasional POP';

    protected static ?string $navigationLabel = 'Perubahan Bulanan';

    protected static ?string $title = 'Laporan Perubahan Bulanan (Pasang Baru & Berhenti)';

    protected static ?int $navigationSort = 5;

    /**
     * Reactive filter state.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Active table bucket tab: new | lost | disabled | renamed.
     */
    public string $activeBucket = 'new';

    public function mount(MonthlyCustomerDiffService $diffService): void
    {
        [$fromPeriod, $toPeriod] = $diffService->defaultPeriodPair();

        $this->form->fill([
            'from_period' => $fromPeriod,
            'to_period' => $toPeriod,
            'router_id' => null,
            'kelurahan_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Filter Perbandingan Periode')
                    ->icon('callysta-diff')
                    ->iconColor('primary')
                    ->description('Bandingkan 2 periode sync bulanan untuk mendeteksi Pasang Baru, Hilang / Berhenti, Isolir / Disabled, dan Rename Username via MAC (caller-id).')
                    ->columns(4)
                    ->schema([
                        Select::make('from_period')
                            ->label('Periode Pembanding (Awal)')
                            ->placeholder('Pilih periode awal')
                            ->options(fn (MonthlyCustomerDiffService $service): array => $service->periodOptions())
                            ->live(),
                        Select::make('to_period')
                            ->label('Periode Target (Akhir)')
                            ->placeholder('Pilih periode akhir')
                            ->options(fn (MonthlyCustomerDiffService $service): array => $service->periodOptions())
                            ->live(),
                        Select::make('router_id')
                            ->label('Filter POP / Router')
                            ->placeholder('Semua POP')
                            ->options(fn (): array => Router::query()
                                ->where('router_type', Router::TYPE_POP_PPPOE)
                                ->orderBy('area_code')
                                ->get()
                                ->mapWithKeys(fn (Router $r): array => [$r->id => "{$r->area_code} — {$r->name}"])
                                ->all())
                            ->searchable()
                            ->live(),
                        Select::make('kelurahan_id')
                            ->label('Filter Lokasi / Kelurahan')
                            ->placeholder('Semua Lokasi')
                            ->options(fn (): array => Kelurahan::query()
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Kelurahan $k): array => [$k->id => "{$k->code} — {$k->name}"])
                                ->all())
                            ->searchable()
                            ->live(),
                    ]),
            ]);
    }

    public function setBucket(string $bucket): void
    {
        if (in_array($bucket, ['new', 'lost', 'disabled', 'renamed'], true)) {
            $this->activeBucket = $bucket;
        }
    }

    /**
     * Compute diff summary, table buckets, and WhatsApp report text for current filters.
     *
     * @return array<string, mixed>
     */
    public function getDiffData(): array
    {
        $diffService = app(MonthlyCustomerDiffService::class);
        $telegram = app(TelegramNotifierService::class);

        $fromPeriod = is_string($this->data['from_period'] ?? null) ? $this->data['from_period'] : null;
        $toPeriod = is_string($this->data['to_period'] ?? null) ? $this->data['to_period'] : null;
        $routerId = filled($this->data['router_id'] ?? null) ? (int) $this->data['router_id'] : null;
        $kelurahanId = filled($this->data['kelurahan_id'] ?? null) ? (int) $this->data['kelurahan_id'] : null;

        $diff = $diffService->compare($fromPeriod, $toPeriod, $routerId, $kelurahanId);
        $whatsappText = $diffService->formatWhatsappReport($diff, $routerId, $kelurahanId);

        return [
            'diff' => $diff,
            'whatsapp_text' => $whatsappText,
            'telegram_ready' => $telegram->isReady(),
            'telegram_settings_url' => TelegramSettings::getUrl(),
        ];
    }

    public function notifyCopied(): void
    {
        Notification::make()
            ->title('Laporan perubahan disalin ke clipboard')
            ->body('Siap ditempel (Ctrl+V) ke grup WhatsApp operasional atau penagihan.')
            ->success()
            ->send();
    }

    public function sendToTelegram(
        MonthlyCustomerDiffService $diffService,
        TelegramNotifierService $telegram,
    ): void {
        if (! $telegram->isReady()) {
            Notification::make()
                ->title('Bot Telegram belum aktif')
                ->body('Aktifkan & isi Bot Token serta Chat ID di menu Backup & Log → Notifikasi Telegram terlebih dahulu.')
                ->warning()
                ->send();

            return;
        }

        $fromPeriod = is_string($this->data['from_period'] ?? null) ? $this->data['from_period'] : null;
        $toPeriod = is_string($this->data['to_period'] ?? null) ? $this->data['to_period'] : null;
        $routerId = filled($this->data['router_id'] ?? null) ? (int) $this->data['router_id'] : null;
        $kelurahanId = filled($this->data['kelurahan_id'] ?? null) ? (int) $this->data['kelurahan_id'] : null;

        if (blank($fromPeriod) || blank($toPeriod)) {
            Notification::make()
                ->title('Periode perbandingan belum dipilih')
                ->warning()
                ->send();

            return;
        }

        try {
            $diff = $diffService->compare($fromPeriod, $toPeriod, $routerId, $kelurahanId);
            $html = $diffService->formatTelegramReport($diff, $routerId, $kelurahanId);
            $telegram->sendMessage($html);

            Notification::make()
                ->title('Ringkasan perubahan terkirim ke Telegram')
                ->body("Periode {$fromPeriod} → {$toPeriod} berhasil dikirim ke Bot Telegram.")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Gagal mengirim ke Telegram')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
