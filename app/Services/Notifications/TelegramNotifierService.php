<?php

namespace App\Services\Notifications;

use App\Models\BackupLog;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Services\Mikrotik\MikrotikSyncResult;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class TelegramNotifierService
{
    /**
     * Load active Telegram configuration (encrypted UI settings take precedence over .env).
     *
     * @return array{
     *     enabled: bool,
     *     bot_token: ?string,
     *     chat_id: ?string,
     *     notify_backup_success: bool,
     *     notify_backup_failed: bool,
     *     notify_sync_failed: bool,
     *     notify_sync_summary: bool
     * }
     */
    public function getSettings(): array
    {
        $stored = $this->readStoredSettings();

        $botToken = $stored['bot_token'] ?? config('telegram_pop.bot_token');
        $chatId = $stored['chat_id'] ?? config('telegram_pop.chat_id');
        $enabled = array_key_exists('enabled', $stored)
            ? (bool) $stored['enabled']
            : (bool) config('telegram_pop.enabled', false);

        return [
            'enabled' => $enabled,
            'bot_token' => is_string($botToken) && trim($botToken) !== '' ? trim($botToken) : null,
            'chat_id' => is_string($chatId) && trim($chatId) !== '' ? trim($chatId) : null,
            'notify_backup_success' => array_key_exists('notify_backup_success', $stored) ? (bool) $stored['notify_backup_success'] : true,
            'notify_backup_failed' => array_key_exists('notify_backup_failed', $stored) ? (bool) $stored['notify_backup_failed'] : true,
            'notify_sync_failed' => array_key_exists('notify_sync_failed', $stored) ? (bool) $stored['notify_sync_failed'] : true,
            'notify_sync_summary' => array_key_exists('notify_sync_summary', $stored) ? (bool) $stored['notify_sync_summary'] : false,
        ];
    }

    /**
     * Save Telegram settings encrypted on disk (preserving existing bot_token when omitted).
     *
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data): void
    {
        $current = $this->getSettings();

        $botToken = isset($data['bot_token']) && is_string($data['bot_token']) && trim($data['bot_token']) !== ''
            ? trim($data['bot_token'])
            : $current['bot_token'];

        $chatId = isset($data['chat_id']) && is_string($data['chat_id']) && trim($data['chat_id']) !== ''
            ? trim($data['chat_id'])
            : null;

        $payload = [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'bot_token' => $botToken,
            'chat_id' => $chatId,
            'notify_backup_success' => (bool) ($data['notify_backup_success'] ?? true),
            'notify_backup_failed' => (bool) ($data['notify_backup_failed'] ?? true),
            'notify_sync_failed' => (bool) ($data['notify_sync_failed'] ?? true),
            'notify_sync_summary' => (bool) ($data['notify_sync_summary'] ?? false),
            'updated_at' => now()->toIso8601String(),
        ];

        $path = $this->settingsPath();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($path, Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)));
    }

    /**
     * Check whether Telegram notifications are active and configured.
     */
    public function isReady(): bool
    {
        $settings = $this->getSettings();

        return $settings['enabled']
            && filled($settings['bot_token'])
            && filled($settings['chat_id']);
    }

    /**
     * Send an HTML-formatted message to Telegram (throws RuntimeException on explicit send/test).
     */
    public function sendMessage(string $htmlText, ?string $overrideToken = null, ?string $overrideChatId = null): void
    {
        $settings = $this->getSettings();
        $token = $overrideToken !== null && trim($overrideToken) !== '' ? trim($overrideToken) : $settings['bot_token'];
        $chatId = $overrideChatId !== null && trim($overrideChatId) !== '' ? trim($overrideChatId) : $settings['chat_id'];

        if (blank($token) || blank($chatId)) {
            throw new RuntimeException('Bot Token dan Chat ID Telegram wajib diisi terlebih dahulu.');
        }

        $url = "https://api.telegram.org/bot{$token}/sendMessage";

        $response = Http::asForm()
            ->connectTimeout(5)
            ->timeout(10)
            ->post($url, [
                'chat_id' => $chatId,
                'text' => $htmlText,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            $desc = $response->json('description') ?? $response->body();

            throw new RuntimeException("Telegram API gagal (HTTP {$response->status()}): {$desc}");
        }
    }

    /**
     * Detect recent chat IDs from Telegram Bot getUpdates (helpful for initial setup).
     *
     * @return list<array{chat_id: string, title: string, type: string}>
     */
    public function detectRecentChats(?string $overrideToken = null): array
    {
        $settings = $this->getSettings();
        $token = $overrideToken !== null && trim($overrideToken) !== '' ? trim($overrideToken) : $settings['bot_token'];

        if (blank($token)) {
            throw new RuntimeException('Masukkan Bot Token dari @BotFather terlebih dahulu.');
        }

        $response = Http::connectTimeout(5)
            ->timeout(10)
            ->get("https://api.telegram.org/bot{$token}/getUpdates");

        if (! $response->successful() || $response->json('ok') !== true) {
            $desc = $response->json('description') ?? $response->body();

            throw new RuntimeException("Gagal memeriksa getUpdates Telegram: {$desc}");
        }

        $updates = $response->json('result');
        if (! is_array($updates)) {
            return [];
        }

        $chats = [];
        foreach ($updates as $update) {
            $chat = $update['message']['chat']
                ?? $update['my_chat_member']['chat']
                ?? $update['channel_post']['chat']
                ?? null;

            if (! is_array($chat) || ! isset($chat['id'])) {
                continue;
            }

            $id = (string) $chat['id'];
            $title = trim((string) ($chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''))));
            $type = (string) ($chat['type'] ?? 'chat');

            $chats[$id] = [
                'chat_id' => $id,
                'title' => $title !== '' ? $title : $id,
                'type' => $type,
            ];
        }

        return array_values($chats);
    }

    /**
     * Send notification when a router backup completes (never throws).
     */
    public function notifyBackupCompleted(BackupLog $log): void
    {
        $settings = $this->getSettings();
        if (! $this->isReady() || ! $settings['notify_backup_success']) {
            return;
        }

        $router = $log->router;
        $popLabel = $router ? $this->esc("{$router->area_code} — {$router->name}") : 'Router POP';
        $statusText = $log->status === 'uploaded' ? 'Terupload / Tersinkron ke Drive' : 'Tersimpan Lokal';
        $duration = $log->duration_ms !== null ? number_format($log->duration_ms / 1000, 2).' dtk' : '-';

        $lines = [
            '<b>[BACKUP .RSC BERHASIL] Callysta POP</b>',
            "POP: <b>{$popLabel}</b>",
            'File: <code>'.$this->esc((string) ($log->file_name ?? '-')).'</code> ('.$this->esc($log->formattedFileSize() ?? '-').')',
            "Status: {$statusText}",
            'Folder: <code>'.$this->esc((string) ($log->gdrive_folder_path ?? $log->local_path ?? '-')).'</code>',
            "Durasi: {$duration} · ".now()->format('d M Y H:i').' WIB',
        ];

        if (filled($log->error_message)) {
            $lines[] = 'Catatan: '.$this->esc($log->error_message);
        }

        $this->sendSafely(implode("\n", $lines));
    }

    /**
     * Send alert when a router backup fails (never throws).
     */
    public function notifyBackupFailed(BackupLog $log): void
    {
        $settings = $this->getSettings();
        if (! $this->isReady() || ! $settings['notify_backup_failed']) {
            return;
        }

        $router = $log->router;
        $popLabel = $router ? $this->esc("{$router->area_code} — {$router->name}") : 'Router POP';

        $lines = [
            '<b>[ALERT: BACKUP .RSC GAGAL] Callysta POP</b>',
            "POP: <b>{$popLabel}</b>",
            'Pemicu: '.$this->esc($log->trigger_type === 'scheduled' ? 'Terjadwal' : 'Manual'),
            'Error: <code>'.$this->esc(mb_substr((string) ($log->error_message ?? 'Unknown error'), 0, 300)).'</code>',
            'Waktu: '.now()->format('d M Y H:i').' WIB',
        ];

        $this->sendSafely(implode("\n", $lines));
    }

    /**
     * Send optional summary when PPPoE sync succeeds (never throws).
     */
    public function notifySyncCompleted(MikrotikSyncResult $result): void
    {
        $settings = $this->getSettings();
        if (! $this->isReady() || ! $settings['notify_sync_summary']) {
            return;
        }

        $batch = $result->batch;
        $router = $batch->router;
        $popLabel = $router ? $this->esc("{$router->area_code} — {$router->name}") : 'Router POP';

        $lines = [
            '<b>[SYNC PPPoE SELESAI] Callysta POP</b>',
            "POP: <b>{$popLabel}</b> (Periode {$this->esc($batch->period_month)})",
            "Secret: <b>{$batch->total_secrets}</b> · Online: <b>{$batch->total_active}</b>",
            "Standar: <b>{$batch->total_standard}</b> ({$batch->standardComplianceRate()}%) · Audit: <b>{$batch->total_non_standard}</b>",
        ];

        if ($result->migratedOverridesCount > 0) {
            $lines[] = "Migrasi MAC terdeteksi: <b>{$result->migratedOverridesCount}</b>";
        }

        $lines[] = 'Waktu: '.now()->format('d M Y H:i').' WIB';

        $this->sendSafely(implode("\n", $lines));
    }

    /**
     * Send alert when PPPoE sync fails (never throws).
     */
    public function notifySyncFailed(Router $router, SyncBatch $batch, string $errorMessage): void
    {
        $settings = $this->getSettings();
        if (! $this->isReady() || ! $settings['notify_sync_failed']) {
            return;
        }

        $popLabel = $this->esc("{$router->area_code} — {$router->name}");

        $lines = [
            '<b>[ALERT: SYNC PPPoE GAGAL] Callysta POP</b>',
            "POP: <b>{$popLabel}</b> ({$this->esc($router->host)}:{$router->rest_port})",
            'Periode: '.$this->esc($batch->period_month),
            'Error: <code>'.$this->esc(mb_substr($errorMessage, 0, 300)).'</code>',
            'Waktu: '.now()->format('d M Y H:i').' WIB',
        ];

        $this->sendSafely(implode("\n", $lines));
    }

    /**
     * Send message safely without letting Telegram network failures interrupt Sync/Backup jobs.
     */
    private function sendSafely(string $htmlText): void
    {
        try {
            $this->sendMessage($htmlText);
        } catch (Throwable $exception) {
            Log::warning('Telegram notification failed: '.$exception->getMessage());
        }
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function settingsPath(): string
    {
        return (string) config('telegram_pop.settings_path', storage_path('app/private/telegram-settings.enc'));
    }

    /**
     * @return array<string, mixed>
     */
    private function readStoredSettings(): array
    {
        $path = $this->settingsPath();
        if (! is_file($path)) {
            return [];
        }

        try {
            $raw = file_get_contents($path);
            if ($raw === false || trim($raw) === '') {
                return [];
            }

            $decoded = json_decode(Crypt::decryptString($raw), true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }
}
