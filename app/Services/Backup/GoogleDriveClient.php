<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleDriveClient
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const DRIVE_FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const DRIVE_UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    private const DRIVE_ABOUT_URL = 'https://www.googleapis.com/drive/v3/about';

    private const SCOPE_DRIVE_FILE = 'https://www.googleapis.com/auth/drive.file';

    /**
     * Check whether OAuth 2.0 Client ID & Client Secret are configured.
     */
    public function hasOAuthAppCredentials(): bool
    {
        return filled(config('backup_pop.google_drive.client_id'))
            && filled(config('backup_pop.google_drive.client_secret'));
    }

    /**
     * Check whether Google Drive is fully connected and ready for automatic uploads.
     */
    public function isConnected(): bool
    {
        return $this->hasOAuthAppCredentials() && filled($this->getRefreshToken());
    }

    /**
     * Return root folder name on Google Drive (default: Backup-MikroTik).
     */
    public function rootFolderName(): string
    {
        $root = trim((string) config('backup_pop.google_drive.root_folder', 'Backup-MikroTik'), '/ ');

        return $root !== '' ? $root : 'Backup-MikroTik';
    }

    /**
     * Resolve the OAuth 2.0 callback URI.
     */
    public function redirectUri(): string
    {
        $configured = config('backup_pop.google_drive.redirect_uri');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return route('google-drive.callback');
    }

    /**
     * Build the Google OAuth 2.0 consent URL requesting offline refresh_token access.
     */
    public function buildAuthorizationUrl(string $state): string
    {
        if (! $this->hasOAuthAppCredentials()) {
            throw new RuntimeException('GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET belum diisi di file .env.');
        }

        $query = http_build_query([
            'client_id' => config('backup_pop.google_drive.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE_DRIVE_FILE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return self::AUTH_URL.'?'.$query;
    }

    /**
     * Exchange OAuth 2.0 authorization code for tokens and persist the encrypted refresh token.
     *
     * @return array{refresh_token: string, connected_at: string}
     */
    public function exchangeAuthorizationCode(string $code): array
    {
        if (! $this->hasOAuthAppCredentials()) {
            throw new RuntimeException('Konfigurasi Google Drive OAuth belum lengkap.');
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => config('backup_pop.google_drive.client_id'),
                'client_secret' => config('backup_pop.google_drive.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

        if (! $response->successful()) {
            $err = $response->json('error_description') ?? $response->json('error') ?? $response->body();

            throw new RuntimeException("Gagal menukar kode OAuth Google Drive: {$err}");
        }

        $refreshToken = $response->json('refresh_token');
        if (! is_string($refreshToken) || trim($refreshToken) === '') {
            throw new RuntimeException(
                'Google tidak mengembalikan refresh_token. Pastikan akses aplikasi dicabut dulu di akun Google atau ulangi dengan prompt consent.'
            );
        }

        $payload = [
            'refresh_token' => trim($refreshToken),
            'connected_at' => now()->toIso8601String(),
        ];

        $this->storeTokenPayload($payload);

        return $payload;
    }

    /**
     * Remove stored local OAuth refresh token.
     */
    public function disconnect(): void
    {
        $path = $this->tokenStoragePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Return token source metadata for display in Settings UI.
     *
     * @return array{connected: bool, source: ?string, connected_at: ?string}
     */
    public function connectionStatus(): array
    {
        $stored = $this->readStoredTokenPayload();
        if ($stored !== null && filled($stored['refresh_token'] ?? null)) {
            return [
                'connected' => $this->hasOAuthAppCredentials(),
                'source' => 'oauth_storage',
                'connected_at' => is_string($stored['connected_at'] ?? null) ? $stored['connected_at'] : null,
            ];
        }

        if (filled(config('backup_pop.google_drive.refresh_token'))) {
            return [
                'connected' => $this->hasOAuthAppCredentials(),
                'source' => 'env',
                'connected_at' => null,
            ];
        }

        return [
            'connected' => false,
            'source' => null,
            'connected_at' => null,
        ];
    }

    /**
     * Test Google Drive OAuth connection and return the connected Google user profile.
     *
     * @return array{name: ?string, email: ?string}
     */
    public function testConnection(): array
    {
        $accessToken = $this->fetchAccessToken();

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(15)
            ->get(self::DRIVE_ABOUT_URL, [
                'fields' => 'user(displayName,emailAddress)',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Gagal memeriksa akun Google Drive (HTTP {$response->status()}): {$response->body()}");
        }

        return [
            'name' => $response->json('user.displayName'),
            'email' => $response->json('user.emailAddress'),
        ];
    }

    /**
     * Upload or update a local .rsc file to Google Drive under the given folder path (e.g. Backup-MikroTik/2026-12).
     *
     * @return array{file_id: string, web_url: ?string, folder_path: string}
     */
    public function uploadRscFile(string $localFullPath, string $fileName, string $folderPath): array
    {
        if (! is_file($localFullPath)) {
            throw new RuntimeException("File backup lokal tidak ditemukan: {$localFullPath}");
        }

        $content = file_get_contents($localFullPath);
        if ($content === false) {
            throw new RuntimeException("Gagal membaca file backup lokal: {$localFullPath}");
        }

        $accessToken = $this->fetchAccessToken();
        $folderId = $this->ensureFolderPath($accessToken, $folderPath);
        $existingFileId = $this->findFileInFolder($accessToken, $fileName, $folderId);

        $boundary = 'callysta_boundary_'.bin2hex(random_bytes(8));

        $metadata = $existingFileId !== null
            ? ['name' => $fileName]
            : ['name' => $fileName, 'parents' => [$folderId]];

        $body = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .json_encode($metadata, JSON_THROW_ON_ERROR)."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: text/plain; charset=UTF-8\r\n\r\n"
            .$content."\r\n"
            ."--{$boundary}--";

        $request = Http::withToken($accessToken)
            ->timeout(60)
            ->withBody($body, "multipart/related; boundary={$boundary}");

        if ($existingFileId !== null) {
            $url = self::DRIVE_UPLOAD_URL."/{$existingFileId}?uploadType=multipart&fields=id,name,webViewLink";
            $response = $request->patch($url);
        } else {
            $url = self::DRIVE_UPLOAD_URL.'?uploadType=multipart&fields=id,name,webViewLink';
            $response = $request->post($url);
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                "Upload ke Google Drive gagal (HTTP {$response->status()}): {$response->body()}"
            );
        }

        $fileId = $response->json('id');
        if (! is_string($fileId) || $fileId === '') {
            throw new RuntimeException('Google Drive tidak mengembalikan file ID setelah upload.');
        }

        return [
            'file_id' => $fileId,
            'web_url' => $response->json('webViewLink') ?: "https://drive.google.com/file/d/{$fileId}/view",
            'folder_path' => $folderPath,
        ];
    }

    /**
     * Ensure every nested folder segment (e.g. Backup-MikroTik -> 2026-12) exists and return leaf folder ID.
     */
    private function ensureFolderPath(string $accessToken, string $folderPath): string
    {
        $segments = array_values(array_filter(
            explode('/', trim($folderPath, '/')),
            static fn (string $part): bool => trim($part) !== '',
        ));

        if ($segments === []) {
            return 'root';
        }

        $parentId = 'root';

        foreach ($segments as $segment) {
            $existingId = $this->findFolder($accessToken, $segment, $parentId);
            $parentId = $existingId ?? $this->createFolder($accessToken, $segment, $parentId);
        }

        return $parentId;
    }

    /**
     * Find a non-trashed folder by name under parentId.
     */
    private function findFolder(string $accessToken, string $name, string $parentId): ?string
    {
        $escapedName = str_replace("'", "\\'", $name);
        $query = "name = '{$escapedName}' and mimeType = 'application/vnd.google-apps.folder' and '{$parentId}' in parents and trashed = false";

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(20)
            ->get(self::DRIVE_FILES_URL, [
                'q' => $query,
                'fields' => 'files(id, name)',
                'pageSize' => 1,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Gagal mencari folder '{$name}' di Google Drive (HTTP {$response->status()}).");
        }

        $fileId = $response->json('files.0.id');

        return is_string($fileId) && $fileId !== '' ? $fileId : null;
    }

    /**
     * Create a folder under parentId and return its Drive ID.
     */
    private function createFolder(string $accessToken, string $name, string $parentId): string
    {
        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(20)
            ->post(self::DRIVE_FILES_URL.'?fields=id', [
                'name' => $name,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parentId],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("Gagal membuat folder '{$name}' di Google Drive (HTTP {$response->status()}): {$response->body()}");
        }

        $folderId = $response->json('id');
        if (! is_string($folderId) || $folderId === '') {
            throw new RuntimeException("Google Drive tidak mengembalikan ID folder '{$name}'.");
        }

        return $folderId;
    }

    /**
     * Check if a file with exact name already exists in folderId.
     */
    private function findFileInFolder(string $accessToken, string $fileName, string $folderId): ?string
    {
        $escapedName = str_replace("'", "\\'", $fileName);
        $query = "name = '{$escapedName}' and '{$folderId}' in parents and trashed = false";

        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(20)
            ->get(self::DRIVE_FILES_URL, [
                'q' => $query,
                'fields' => 'files(id)',
                'pageSize' => 1,
            ]);

        if (! $response->successful()) {
            return null;
        }

        $fileId = $response->json('files.0.id');

        return is_string($fileId) && $fileId !== '' ? $fileId : null;
    }

    /**
     * Exchange stored refresh_token for a short-lived Google OAuth 2.0 access_token.
     */
    private function fetchAccessToken(): string
    {
        if (! $this->hasOAuthAppCredentials()) {
            throw new RuntimeException('GOOGLE_DRIVE_CLIENT_ID dan GOOGLE_DRIVE_CLIENT_SECRET belum diatur di .env.');
        }

        $refreshToken = $this->getRefreshToken();
        if ($refreshToken === null) {
            throw new RuntimeException('Google Drive belum terhubung. Hubungkan terlebih dahulu di menu Backup & Log → Pengaturan Google Drive.');
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post(self::TOKEN_URL, [
                'client_id' => config('backup_pop.google_drive.client_id'),
                'client_secret' => config('backup_pop.google_drive.client_secret'),
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            $err = $response->json('error_description') ?? $response->json('error') ?? $response->body();

            throw new RuntimeException("Gagal memperbarui token Google Drive OAuth 2.0: {$err}");
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Respons OAuth Google Drive tidak berisi access_token.');
        }

        return $accessToken;
    }

    /**
     * Resolve refresh token from encrypted local storage first, then .env fallback.
     */
    private function getRefreshToken(): ?string
    {
        $stored = $this->readStoredTokenPayload();
        if ($stored !== null && is_string($stored['refresh_token'] ?? null) && trim($stored['refresh_token']) !== '') {
            return trim($stored['refresh_token']);
        }

        $envToken = config('backup_pop.google_drive.refresh_token');

        return is_string($envToken) && trim($envToken) !== '' ? trim($envToken) : null;
    }

    private function tokenStoragePath(): string
    {
        return (string) config('backup_pop.google_drive.token_storage_path', storage_path('app/private/gdrive-oauth-token.enc'));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeTokenPayload(array $payload): void
    {
        $path = $this->tokenStoragePath();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readStoredTokenPayload(): ?array
    {
        $path = $this->tokenStoragePath();
        if (! is_file($path)) {
            return null;
        }

        try {
            $raw = file_get_contents($path);
            if ($raw === false || trim($raw) === '') {
                return null;
            }

            $decoded = json_decode(Crypt::decryptString($raw), true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }
}
