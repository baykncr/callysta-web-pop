<?php

namespace App\Models;

use Database\Factories\BackupLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'router_id',
    'triggered_by',
    'trigger_type',
    'status',
    'file_name',
    'local_path',
    'file_size_bytes',
    'sha256_hash',
    'gdrive_folder_path',
    'gdrive_file_id',
    'gdrive_web_url',
    'gdrive_uploaded_at',
    'started_at',
    'finished_at',
    'duration_ms',
    'error_message',
])]
class BackupLog extends Model
{
    /** @use HasFactory<BackupLogFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'gdrive_uploaded_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * Return human-readable backup file size.
     */
    public function formattedFileSize(): ?string
    {
        if ($this->file_size_bytes === null) {
            return null;
        }

        if ($this->file_size_bytes < 1024) {
            return $this->file_size_bytes.' B';
        }

        if ($this->file_size_bytes < 1048576) {
            return number_format($this->file_size_bytes / 1024, 1).' KB';
        }

        return number_format($this->file_size_bytes / 1048576, 2).' MB';
    }

    /**
     * Router backed up in this log.
     *
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /**
     * User who triggered this backup (null if scheduled).
     *
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
