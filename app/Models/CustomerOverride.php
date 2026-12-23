<?php

namespace App\Models;

use Database\Factories\CustomerOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'router_id',
    'pppoe_username',
    'caller_id',
    'display_name',
    'rt',
    'rw',
    'kelurahan_id',
    'suggested_username',
    'migrated_to_username',
    'migrated_at',
    'is_verified',
    'notes',
    'updated_by',
])]
class CustomerOverride extends Model
{
    /** @use HasFactory<CustomerOverrideFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'migrated_at' => 'datetime',
            'is_verified' => 'boolean',
        ];
    }

    /**
     * Router this override belongs to.
     *
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /**
     * Overridden kelurahan.
     *
     * @return BelongsTo<Kelurahan, $this>
     */
    public function kelurahan(): BelongsTo
    {
        return $this->belongsTo(Kelurahan::class);
    }

    /**
     * Admin user who last updated this override.
     *
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Snapshots referencing this override.
     *
     * @return HasMany<CustomerSnapshot, $this>
     */
    public function customerSnapshots(): HasMany
    {
        return $this->hasMany(CustomerSnapshot::class);
    }
}
