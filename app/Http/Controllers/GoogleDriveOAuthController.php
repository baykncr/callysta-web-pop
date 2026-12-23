<?php

namespace App\Http\Controllers;

use App\Filament\Pages\BackupSettings;
use App\Services\Backup\GoogleDriveClient;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class GoogleDriveOAuthController extends Controller
{
    public function redirect(Request $request, GoogleDriveClient $driveClient): RedirectResponse
    {
        if (! $driveClient->hasOAuthAppCredentials()) {
            Notification::make()
                ->title('Client ID / Secret Google Drive belum diisi')
                ->body('Isi GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET di file .env terlebih dahulu.')
                ->danger()
                ->send();

            return redirect()->to(BackupSettings::getUrl());
        }

        $state = Str::random(40);
        $request->session()->put('gdrive_oauth_state', $state);

        return redirect()->away($driveClient->buildAuthorizationUrl($state));
    }

    public function callback(Request $request, GoogleDriveClient $driveClient): RedirectResponse
    {
        $expectedState = $request->session()->pull('gdrive_oauth_state');
        $incomingState = (string) $request->query('state', '');

        if (! is_string($expectedState) || $expectedState === '' || ! hash_equals($expectedState, $incomingState)) {
            Notification::make()
                ->title('Sesi OAuth Google Drive tidak valid')
                ->body('Silakan ulangi proses klik "Hubungkan Google Drive".')
                ->danger()
                ->send();

            return redirect()->to(BackupSettings::getUrl());
        }

        if ($request->filled('error')) {
            Notification::make()
                ->title('Otorisasi Google Drive dibatalkan')
                ->body((string) $request->query('error'))
                ->warning()
                ->send();

            return redirect()->to(BackupSettings::getUrl());
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            Notification::make()
                ->title('Kode otorisasi Google Drive kosong')
                ->danger()
                ->send();

            return redirect()->to(BackupSettings::getUrl());
        }

        try {
            $driveClient->exchangeAuthorizationCode($code);

            Notification::make()
                ->title('Google Drive berhasil terhubung!')
                ->body('Refresh token OAuth 2.0 telah disimpan terenkripsi. Auto-backup kini akan otomatis di-upload ke '.$driveClient->rootFolderName().'/YYYY-MM.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('Gagal menghubungkan Google Drive')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }

        return redirect()->to(BackupSettings::getUrl());
    }
}
