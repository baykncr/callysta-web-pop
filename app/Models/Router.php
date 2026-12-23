<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\RouterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'area_code',
    'router_type',
    'default_kelurahan_id',
    'host',
    'rest_port',
    'rest_use_ssl',
    'rest_verify_ssl',
    'rest_username',
    'rest_password',
    'ssh_port',
    'ssh_username',
    'ssh_password',
    'is_active',
    'auto_backup_enabled',
    'backup_frequency',
    'backup_day_of_week',
    'backup_day_of_month',
    'last_synced_at',
    'last_backed_up_at',
    'notes',
])]
#[Hidden([
    'rest_password',
    'ssh_password',
])]
class Router extends Model
{
    /** @use HasFactory<RouterFactory> */
    use HasFactory;

    public const TYPE_POP_PPPOE = 'pop_pppoe';

    public const TYPE_CORPORATE_BACKUP = 'corporate_backup';

    public const TYPE_SCHOOL_BACKUP = 'school_backup';

    public const FREQ_DAILY = 'daily';

    public const FREQ_WEEKLY = 'weekly';

    public const FREQ_MONTHLY = 'monthly';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rest_port' => 'integer',
            'rest_use_ssl' => 'boolean',
            'rest_verify_ssl' => 'boolean',
            'rest_username' => 'encrypted',
            'rest_password' => 'encrypted',
            'ssh_port' => 'integer',
            'ssh_username' => 'encrypted',
            'ssh_password' => 'encrypted',
            'is_active' => 'boolean',
            'auto_backup_enabled' => 'boolean',
            'backup_day_of_week' => 'integer',
            'backup_day_of_month' => 'integer',
            'last_synced_at' => 'datetime',
            'last_backed_up_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        return [
            self::TYPE_POP_PPPOE => 'POP PPPoE (Sync + Backup)',
            self::TYPE_CORPORATE_BACKUP => 'Korporat (Backup .rsc Saja)',
            self::TYPE_SCHOOL_BACKUP => 'Sekolah (Backup .rsc Saja)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function frequencyOptions(): array
    {
        return [
            self::FREQ_DAILY => 'Harian (Setiap Hari)',
            self::FREQ_WEEKLY => 'Mingguan (Pilih Hari)',
            self::FREQ_MONTHLY => 'Bulanan (Pilih Tanggal)',
        ];
    }

    /**
     * ISO-8601 day of week options (1 = Senin .. 7 = Minggu).
     *
     * @return array<int, string>
     */
    public static function dayOfWeekOptions(): array
    {
        return [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];
    }

    /**
     * Day of month options (1..28, safe for every month including February).
     *
     * @return array<int, string>
     */
    public static function dayOfMonthOptions(): array
    {
        $options = [];
        for ($day = 1; $day <= 28; $day++) {
            $options[$day] = "Tanggal {$day}";
        }

        return $options;
    }

    /**
     * Normalize area code to uppercase trimmed string.
     */
    protected function areaCode(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value !== null ? strtoupper(trim($value)) : null,
        );
    }

    /**
     * Determine whether this router is a corporate backup-only device.
     */
    public function isCorporateBackup(): bool
    {
        return $this->router_type === self::TYPE_CORPORATE_BACKUP;
    }

    /**
     * Determine whether this router is a school backup-only device.
     */
    public function isSchoolBackup(): bool
    {
        return $this->router_type === self::TYPE_SCHOOL_BACKUP;
    }

    /**
     * Determine whether this router is backup-only (Korporat or Sekolah, no PPPoE sync).
     */
    public function isBackupOnly(): bool
    {
        return in_array($this->router_type, [
            self::TYPE_CORPORATE_BACKUP,
            self::TYPE_SCHOOL_BACKUP,
        ], true);
    }

    /**
     * Determine whether this router is a PPPoE POP device.
     */
    public function isPopPppoe(): bool
    {
        return ! $this->isBackupOnly();
    }

    /**
     * Check whether this router is due for scheduled auto-backup on the given date.
     */
    public function isBackupDueOn(CarbonInterface $date): bool
    {
        if (! $this->auto_backup_enabled) {
            return false;
        }

        $frequency = $this->backup_frequency ?: self::FREQ_DAILY;

        return match ($frequency) {
            self::FREQ_WEEKLY => $date->dayOfWeekIso === (int) ($this->backup_day_of_week ?: 7),
            self::FREQ_MONTHLY => $date->day === (int) ($this->backup_day_of_month ?: 1),
            default => true,
        };
    }

    /**
     * Human-readable schedule summary for tables and badges.
     */
    public function backupScheduleLabel(): string
    {
        if (! $this->auto_backup_enabled) {
            return 'Nonaktif';
        }

        $frequency = $this->backup_frequency ?: self::FREQ_DAILY;

        return match ($frequency) {
            self::FREQ_WEEKLY => 'Mingguan ('.(self::dayOfWeekOptions()[(int) ($this->backup_day_of_week ?: 7)] ?? 'Minggu').')',
            self::FREQ_MONTHLY => 'Bulanan (Tgl '.((int) ($this->backup_day_of_month ?: 1)).')',
            default => 'Harian',
        };
    }

    /**
     * Root subfolder group for backup-only router types ("Korporat" or "Sekolah").
     */
    public function backupGroupFolder(): ?string
    {
        return match ($this->router_type) {
            self::TYPE_CORPORATE_BACKUP => 'Korporat',
            self::TYPE_SCHOOL_BACKUP => 'Sekolah',
            default => null,
        };
    }

    /**
     * Build sanitized folder name for dedicated client backup folders (Korporat / Sekolah).
     */
    public function clientFolderName(): string
    {
        $clean = preg_replace('/[\\\\\/:*?"<>|]+/', ' ', (string) $this->name) ?? '';
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?? '';
        $clean = trim($clean, ". \t\n\r\0\x0B");

        if ($clean !== '') {
            return $clean;
        }

        $fallback = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $this->area_code) ?? '';

        return $fallback !== '' ? $fallback : ($this->backupGroupFolder() ?? 'Client');
    }

    /**
     * Alias for clientFolderName() kept for compatibility.
     */
    public function corporateFolderName(): string
    {
        return $this->clientFolderName();
    }

    /**
     * Build target .rsc filename for the given timestamp:
     * - Korporat / Sekolah: NamaPelanggan-DDMMYYYY.rsc (e.g. SMKKesatriaan-23122026.rsc)
     * - POP PPPoE: KODE_YYYY-MM-DD.rsc (e.g. KSTR_2026-12-23.rsc)
     */
    public function backupFileName(CarbonInterface $at): string
    {
        if ($this->isBackupOnly()) {
            $compactName = preg_replace('/[^A-Za-z0-9]+/', '', (string) $this->name) ?? '';
            if ($compactName === '') {
                $compactName = preg_replace('/[^A-Za-z0-9]+/', '', (string) $this->area_code) ?? ($this->backupGroupFolder() ?? 'Client');
            }

            return "{$compactName}-{$at->format('dmY')}.rsc";
        }

        $safeCode = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', (string) $this->area_code) ?? '');
        $safeCode = $safeCode !== '' ? $safeCode : 'POP';

        return "{$safeCode}_{$at->format('Y-m-d')}.rsc";
    }

    /**
     * Build relative backup subfolder path (forward-slash normalized):
     * - Korporat: Korporat/{Nama Pelanggan}
     * - Sekolah:  Sekolah/{Nama Sekolah}
     * - POP PPPoE: YYYY-MM
     */
    public function backupSubFolderPath(CarbonInterface $at): string
    {
        $group = $this->backupGroupFolder();
        if ($group !== null) {
            return $group.'/'.$this->clientFolderName();
        }

        return $at->format('Y-m');
    }

    /**
     * Build the MikroTik RouterOS v7 REST API base URL.
     */
    public function restBaseUrl(): string
    {
        $scheme = $this->rest_use_ssl ? 'https' : 'http';

        return sprintf('%s://%s:%d/rest', $scheme, trim($this->host), (int) ($this->rest_port ?? 1414));
    }

    /**
     * Determine whether SSH credentials are configured for backup streaming.
     */
    public function hasSshCredentials(): bool
    {
        return filled($this->ssh_username) && filled($this->ssh_password);
    }

    /**
     * Default kelurahan for customers on this POP router.
     *
     * @return BelongsTo<Kelurahan, $this>
     */
    public function defaultKelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class, 'default_kelurahan_id');
    }

    /**
     * Local customer overrides belonging to this router.
     *
     * @return HasMany<CustomerOverride, $this>
     */
    public function customerOverrides(): HasMany
    {
        return $this->hasMany(CustomerOverride::class);
    }

    /**
     * Sync batches executed against this router.
     *
     * @return HasMany<SyncBatch, $this>
     */
    public function syncBatches(): HasMany
    {
        return $this->hasMany(SyncBatch::class);
    }

    /**
     * Customer snapshots captured from this router.
     *
     * @return HasMany<CustomerSnapshot, $this>
     */
    public function customerSnapshots(): HasMany
    {
        return $this->hasMany(CustomerSnapshot::class);
    }

    /**
     * Backup logs for this router.
     *
     * @return HasMany<BackupLog, $this>
     */
    public function backupLogs(): HasMany
    {
        return $this->hasMany(BackupLog::class);
    }
}
