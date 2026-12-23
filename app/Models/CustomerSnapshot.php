<?php

namespace App\Models;

use Database\Factories\CustomerSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sync_batch_id',
    'router_id',
    'customer_override_id',
    'kelurahan_id',
    'mikrotik_id',
    'pppoe_username',
    'service',
    'profile',
    'remote_address',
    'caller_id',
    'is_online',
    'is_disabled',
    'uptime',
    'mikrotik_comment',
    'parsed_name',
    'parsed_rt',
    'parsed_rw',
    'parsed_kelurahan_code',
    'is_standard_format',
    'parse_issue',
    'suggested_username',
    'final_name',
    'final_rt',
    'final_rw',
    'is_overridden',
])]
class CustomerSnapshot extends Model
{
    /** @use HasFactory<CustomerSnapshotFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'is_disabled' => 'boolean',
            'is_standard_format' => 'boolean',
            'is_overridden' => 'boolean',
        ];
    }

    /**
     * Format final RT/RW label for display and exports.
     */
    public function rtRwLabel(): ?string
    {
        if (blank($this->final_rt) && blank($this->final_rw)) {
            return null;
        }

        return sprintf('RT %s / RW %s', $this->final_rt ?? '-', $this->final_rw ?? '-');
    }

    /**
     * Sync batch that produced this snapshot.
     *
     * @return BelongsTo<SyncBatch, $this>
     */
    public function syncBatch(): BelongsTo
    {
        return $this->belongsTo(SyncBatch::class);
    }

    /**
     * Router this snapshot belongs to.
     *
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /**
     * Local override applied to this snapshot, if any.
     *
     * @return BelongsTo<CustomerOverride, $this>
     */
    public function customerOverride(): BelongsTo
    {
        return $this->belongsTo(CustomerOverride::class);
    }

    /**
     * Final kelurahan resolved for this snapshot.
     *
     * @return BelongsTo<Kelurahan, $this>
     */
    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }
}
