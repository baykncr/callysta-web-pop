<?php

namespace App\Services\Backup;

use RuntimeException;
use Throwable;

class LocalMirrorBackupService
{
    /**
     * Get the active mirror folder path (UI setting takes precedence over .env).
     */
    public function getMirrorPath(): ?string
    {
        $stored = $this->readStoredConfig();
        if (array_key_exists('mirror_path', $stored)) {
            $val = is_string($stored['mirror_path']) ? trim($stored['mirror_path']) : '';

            return $val !== '' ? rtrim($val, '/\\') : null;
        }

        $envPath = config('backup_pop.mirror_path');

        return is_string($envPath) && trim($envPath) !== ''
            ? rtrim(trim($envPath), '/\\')
            : null;
    }

    /**
     * Persist mirror folder path from Filament UI settings.
     */
    public function saveMirrorPath(?string $path): ?string
    {
        $normalized = is_string($path) && trim($path) !== ''
            ? rtrim(trim($path), '/\\')
            : null;

        $configFile = $this->settingsFilePath();
        $dir = dirname($configFile);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($configFile, json_encode([
            'mirror_path' => $normalized,
            'updated_at' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $normalized;
    }

    /**
     * Determine whether mirror backup is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->getMirrorPath() !== null;
    }

    /**
     * Copy an .rsc backup into {mirrorPath}/{subFolder}/{fileName}.
     * Supports nested subfolders such as "2026-12" or "Korporat/SMK Kesatriaan".
     *
     * @return array{folder_path: string, full_path: string}
     */
    public function copyRscToMirror(string $rscContent, string $subFolder, string $fileName): array
    {
        $basePath = $this->getMirrorPath();
        if ($basePath === null) {
            throw new RuntimeException('Folder tujuan Google Drive Desktop / Mirror belum diatur.');
        }

        $normalizedSub = trim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subFolder), DIRECTORY_SEPARATOR);
        $targetDir = $normalizedSub !== ''
            ? $basePath.DIRECTORY_SEPARATOR.$normalizedSub
            : $basePath;

        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0755, true) && ! is_dir($targetDir)) {
            throw new RuntimeException(
                "Tidak dapat membuat folder '{$targetDir}'. Pastikan Google Drive for Desktop sudah berjalan dan drive tersedia."
            );
        }

        $targetFile = $targetDir.DIRECTORY_SEPARATOR.$fileName;
        $written = @file_put_contents($targetFile, $rscContent);

        if ($written === false) {
            throw new RuntimeException("Gagal menulis file backup ke '{$targetFile}'. Periksa izin tulis folder.");
        }

        return [
            'folder_path' => $targetDir,
            'full_path' => $targetFile,
        ];
    }

    /**
     * Verify that a target folder path can be created and written to.
     */
    public function verifyWritable(?string $path = null): string
    {
        $target = $path !== null ? rtrim(trim($path), '/\\') : $this->getMirrorPath();

        if ($target === null || $target === '') {
            throw new RuntimeException('Path folder belum diisi.');
        }

        if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
            throw new RuntimeException(
                "Folder '{$target}' tidak dapat diakses atau dibuat. Pastikan huruf drive (misal G:\\My Drive) aktif di Windows Explorer."
            );
        }

        $probeFile = $target.DIRECTORY_SEPARATOR.'.callysta-write-test';
        $ok = @file_put_contents($probeFile, 'ok');
        if ($ok === false) {
            throw new RuntimeException("Folder '{$target}' tidak memiliki izin tulis.");
        }
        @unlink($probeFile);

        return $target;
    }

    private function settingsFilePath(): string
    {
        return (string) config('backup_pop.mirror_settings_path', storage_path('app/private/backup-mirror.json'));
    }

    /**
     * @return array<string, mixed>
     */
    private function readStoredConfig(): array
    {
        $file = $this->settingsFilePath();
        if (! is_file($file)) {
            return [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
