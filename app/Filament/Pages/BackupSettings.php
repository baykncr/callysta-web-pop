<?php

namespace App\Filament\Pages;

use App\Services\Backup\GoogleDriveClient;
use App\Services\Backup\LocalMirrorBackupService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;
use UnitEnum;

class BackupSettings extends Page
{
    protected string $view = 'filament.pages.backup-settings';

    protected static string|BackedEnum|null $navigationIcon = 'callysta-ssh-terminal';

    protected static string|UnitEnum|null $navigationGroup = 'Backup & Log';

    protected static ?string $navigationLabel = 'Google Drive & Jadwal';

    protected static ?string $title = 'Pengaturan Auto-Backup & Google Drive';

    protected static ?int $navigationSort = 2;

    public string $mirrorPathInput = '';

    public function mount(LocalMirrorBackupService $mirrorService): void
    {
        $this->mirrorPathInput = (string) ($mirrorService->getMirrorPath() ?? '');
    }

    /**
     * Gather current Google Drive Desktop Mirror, OAuth 2.0, and scheduler status.
     *
     * @return array<string, mixed>
     */
    public function getSettingsInfo(): array
    {
        $client = app(GoogleDriveClient::class);
        $mirrorService = app(LocalMirrorBackupService::class);
        $status = $client->connectionStatus();
        $mirrorPath = $mirrorService->getMirrorPath();

        $quickPresets = [];
        foreach (['G', 'H', 'I', 'D', 'E'] as $letter) {
            if (is_dir("{$letter}:\\My Drive")) {
                $quickPresets[] = "{$letter}:\\My Drive\\Backup-MikroTik";
            } elseif (is_dir("{$letter}:\\")) {
                $quickPresets[] = "{$letter}:\\Backup-MikroTik";
            }
        }

        return [
            'mirror_enabled' => $mirrorPath !== null,
            'mirror_path' => $mirrorPath,
            'mirror_sample_path' => $mirrorPath !== null
                ? $mirrorPath.DIRECTORY_SEPARATOR.now()->format('Y-m').DIRECTORY_SEPARATOR.'KSTR_'.now()->format('Y-m-d').'.rsc'
                : 'G:\\My Drive\\Backup-MikroTik\\'.now()->format('Y-m').'\\KSTR_'.now()->format('Y-m-d').'.rsc',
            'quick_presets' => $quickPresets,
            'has_oauth_credentials' => $client->hasOAuthAppCredentials(),
            'is_connected' => $status['connected'],
            'token_source' => $status['source'],
            'connected_at' => $status['connected_at'],
            'root_folder' => $client->rootFolderName(),
            'sample_path' => $client->rootFolderName().'/'.now()->format('Y-m').'/KTG_'.now()->format('Y-m-d').'.rsc',
            'redirect_uri' => $client->redirectUri(),
            'schedule_time' => (string) config('backup_pop.schedule_time', '02:00'),
            'queue_connection' => (string) config('queue.default', 'database'),
            'connect_url' => route('google-drive.connect'),
        ];
    }

    public function pickPreset(string $path): void
    {
        $this->mirrorPathInput = $path;
    }

    public function saveAndTestMirrorPath(): void
    {
        $mirrorService = app(LocalMirrorBackupService::class);

        try {
            $verified = $mirrorService->verifyWritable($this->mirrorPathInput);
            $mirrorService->saveMirrorPath($verified);
            $this->mirrorPathInput = $verified;

            Notification::make()
                ->title('Folder Google Drive Desktop / Mirror Aktif!')
                ->body("Folder terverifikasi & siap tulis: {$verified}. Setiap backup .rsc kini otomatis tersalin ke sana per bulan (YYYY-MM).")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Gagal mengakses folder tujuan')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    public function disableMirrorPath(): void
    {
        app(LocalMirrorBackupService::class)->saveMirrorPath(null);
        $this->mirrorPathInput = '';

        Notification::make()
            ->title('Sync Folder Mirror dinonaktifkan')
            ->body('Backup tetap tersimpan di storage internal Laravel.')
            ->warning()
            ->send();
    }

    public function testGoogleDrive(): void
    {
        try {
            $profile = app(GoogleDriveClient::class)->testConnection();
            $account = trim(($profile['name'] ?? '').' ('.($profile['email'] ?? '-').')');

            Notification::make()
                ->title('Koneksi Google Drive OAuth 2.0 Berhasil!')
                ->body("Akun terhubung: {$account}")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Test Koneksi Google Drive Gagal')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }

    public function disconnectGoogleDrive(): void
    {
        app(GoogleDriveClient::class)->disconnect();

        Notification::make()
            ->title('Koneksi Google Drive diputus')
            ->body('Token OAuth lokal telah dihapus. Backup lokal .rsc tetap berjalan normal.')
            ->warning()
            ->send();
    }
}
