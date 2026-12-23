<?php

namespace App\Filament\Pages;

use App\Services\Notifications\TelegramNotifierService;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Throwable;
use UnitEnum;

class TelegramSettings extends Page
{
    protected string $view = 'filament.pages.telegram-settings';

    protected static string|BackedEnum|null $navigationIcon = 'callysta-telegram';

    protected static string|UnitEnum|null $navigationGroup = 'Backup & Log';

    protected static ?string $navigationLabel = 'Notifikasi Telegram';

    protected static ?string $title = 'Pengaturan Notifikasi Bot Telegram';

    protected static ?int $navigationSort = 3;

    /**
     * Form state.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Recent chats detected from Bot API getUpdates.
     *
     * @var list<array{chat_id: string, title: string, type: string}>
     */
    public array $detectedChats = [];

    public function mount(TelegramNotifierService $telegram): void
    {
        $settings = $telegram->getSettings();

        $this->form->fill([
            'enabled' => $settings['enabled'],
            'bot_token' => '',
            'chat_id' => $settings['chat_id'] ?? '',
            'notify_backup_success' => $settings['notify_backup_success'],
            'notify_backup_failed' => $settings['notify_backup_failed'],
            'notify_sync_failed' => $settings['notify_sync_failed'],
            'notify_sync_summary' => $settings['notify_sync_summary'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Kredensial Bot Telegram (Gratis via @BotFather)')
                    ->icon('callysta-telegram')
                    ->iconColor('primary')
                    ->description('Bot Token disimpan terenkripsi lokal (AES-256) di server. Kosongkan kolom Bot Token jika tidak ingin mengganti token yang sudah tersimpan.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Aktifkan Notifikasi Telegram Otomatis')
                            ->helperText('Jika aktif, sistem akan mengirim laporan Backup .rsc dan alert Sync PPPoE secara otomatis.')
                            ->columnSpanFull(),
                        TextInput::make('bot_token')
                            ->label('Bot Token (@BotFather)')
                            ->password()
                            ->revealable()
                            ->placeholder('Contoh: 7123456789:AAHxxxxxxxxxxxxxxxxxxxx')
                            ->helperText(fn (TelegramNotifierService $service): string => filled($service->getSettings()['bot_token'])
                                ? 'Token sudah tersimpan terenkripsi. Biarkan kosong jika tidak ingin mengganti.'
                                : 'Buat bot baru di @BotFather lalu tempel token-nya di sini.'),
                        TextInput::make('chat_id')
                            ->label('Chat ID Tujuan (Pribadi / Grup NOC)')
                            ->placeholder('Contoh: 512345678 atau -1001234567890')
                            ->helperText('Gunakan tombol "Deteksi Chat ID" di bawah setelah mengirim /start ke bot Anda.'),
                    ]),

                Section::make('Jenis Notifikasi Otomatis')
                    ->icon('callysta-audit')
                    ->iconColor('info')
                    ->description('Pilih kejadian operasional POP yang ingin dikirim ke Telegram.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('notify_backup_success')
                            ->label('Backup .rsc Berhasil')
                            ->helperText('Kirim nama file, ukuran, folder tujuan, dan durasi tiap backup selesai.'),
                        Toggle::make('notify_backup_failed')
                            ->label('Alert Backup .rsc Gagal')
                            ->helperText('Kirim peringatan cepat beserta pesan error SSH/Drive.'),
                        Toggle::make('notify_sync_failed')
                            ->label('Alert Sync PPPoE Gagal')
                            ->helperText('Kirim peringatan jika koneksi REST API router timeout atau gagal.'),
                        Toggle::make('notify_sync_summary')
                            ->label('Ringkasan Sync PPPoE Berhasil')
                            ->helperText('Kirim rekap jumlah secret, online, standar, dan migrasi MAC tiap selesai sync.'),
                    ]),
            ]);
    }

    /**
     * Current readiness info for status header strip.
     *
     * @return array{is_ready: bool, enabled: bool, has_token: bool, chat_id: ?string}
     */
    public function getStatusInfo(): array
    {
        $telegram = app(TelegramNotifierService::class);
        $settings = $telegram->getSettings();

        return [
            'is_ready' => $telegram->isReady(),
            'enabled' => $settings['enabled'],
            'has_token' => filled($settings['bot_token']),
            'chat_id' => $settings['chat_id'],
        ];
    }

    public function saveSettings(TelegramNotifierService $telegram): void
    {
        $state = $this->form->getState();
        $telegram->saveSettings($state);

        // Clear plaintext token input from Livewire state after persisting encrypted.
        $this->data['bot_token'] = '';

        Notification::make()
            ->title('Pengaturan Telegram tersimpan')
            ->body($telegram->isReady()
                ? 'Notifikasi Bot Telegram aktif dan siap mengirim alert operasional POP.'
                : 'Pengaturan disimpan. Pastikan toggle Aktif, Bot Token, dan Chat ID sudah terisi untuk mulai mengirim.')
            ->success()
            ->send();
    }

    public function detectChatId(TelegramNotifierService $telegram): void
    {
        $inputToken = is_string($this->data['bot_token'] ?? null) ? trim($this->data['bot_token']) : '';

        try {
            $chats = $telegram->detectRecentChats($inputToken !== '' ? $inputToken : null);
            $this->detectedChats = $chats;

            if ($chats === []) {
                Notification::make()
                    ->title('Belum ada pesan masuk ke bot')
                    ->body('Kirim pesan /start ke bot Anda di Telegram (atau masukkan bot ke grup NOC lalu kirim pesan), kemudian klik Deteksi Chat ID lagi.')
                    ->warning()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Berhasil mendeteksi '.count($chats).' Chat ID')
                ->body('Klik salah satu Chat ID yang muncul di bawah untuk mengisinya otomatis.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Gagal mendeteksi Chat ID')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    public function pickChatId(string $chatId): void
    {
        $this->data['chat_id'] = $chatId;

        Notification::make()
            ->title("Chat ID {$chatId} dipilih")
            ->body('Klik "Simpan Pengaturan" untuk menyimpan perubahan.')
            ->info()
            ->send();
    }

    public function sendTestMessage(TelegramNotifierService $telegram): void
    {
        $inputToken = is_string($this->data['bot_token'] ?? null) ? trim($this->data['bot_token']) : '';
        $inputChatId = is_string($this->data['chat_id'] ?? null) ? trim($this->data['chat_id']) : '';

        try {
            $message = implode("\n", [
                '<b>[TEST KONEKSI BERHASIL] Callysta POP Web</b>',
                'PT. Callysta Total Solusindo — Purwokerto',
                'Bot Telegram siap menerima laporan Auto-Backup .rsc, alert Sync PPPoE, dan ringkasan Perubahan Bulanan.',
                'Waktu: '.now()->format('d M Y H:i:s').' WIB',
            ]);

            $telegram->sendMessage(
                $message,
                $inputToken !== '' ? $inputToken : null,
                $inputChatId !== '' ? $inputChatId : null,
            );

            Notification::make()
                ->title('Pesan Test Terkirim ke Telegram!')
                ->body('Cek chat pribadi atau grup Telegram Anda sekarang.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Gagal Mengirim Pesan Test')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
