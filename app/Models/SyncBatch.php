<?php

namespace App\Models;

use Database\Factories\SyncBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'router_id',
    'triggered_by',
    'period_month',
    'source',
    'status',
    'total_secrets',
    'total_active',
    'total_standard',
    'total_non_standard',
    'started_at',
    'finished_at',
    'duration_ms',
    'error_message',
])]
class SyncBatch extends Model
{
    /** @use HasFactory<SyncBatchFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_secrets' => 'integer',
            'total_active' => 'integer',
            'total_standard' => 'integer',
            'total_non_standard' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'duration_ms' => 'integer',
        ];
    }

    /**
     * Return the latest successful SyncBatch ID per router (optionally scoped to a YYYY-MM period).
     *
     * @return array<int, int>
     */
    public static function latestSuccessfulBatchIds(?string $periodMonth = null): array
    {
        $query = static::query()
            ->where('status', 'success');

        if (filled($periodMonth)) {
            $query->where('period_month', $periodMonth);
        }

        return $query
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('router_id')
            ->pluck('max_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Calculate standard username compliance percentage (0-100).
     */
    public function standardComplianceRate(): float
    {
        if ($this->total_secrets <= 0) {
            return 0.0;
        }

        return round(($this->total_standard / $this->total_secrets) * 100, 1);
    }

    /**
     * Router synced in this batch.
     *
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /**
     * User who triggered this sync batch (null if scheduled).
     *
     * @return BelongsTo<User, $this>
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /**
     * Customer snapshots captured in this batch.
     *
     * @return HasMany<CustomerSnapshot, $this>
     */
    public function customerSnapshots(): HasMany
    {
        return $this->hasMany(CustomerSnapshot::class);
    }
}
