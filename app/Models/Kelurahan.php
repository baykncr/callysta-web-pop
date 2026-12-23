<?php

namespace App\Models;

use Database\Factories\KelurahanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'category',
    'name',
    'kecamatan',
    'kota_kabupaten',
    'is_active',
    'notes',
])]
class Kelurahan extends Model
{
    /** @use HasFactory<KelurahanFactory> */
    use HasFactory;

    public const CATEGORY_KELURAHAN = 'kelurahan';

    public const CATEGORY_SEKOLAH = 'sekolah';

    public const CATEGORY_KANTOR = 'kantor';

    public const CATEGORY_PERUMAHAN = 'perumahan';

    public const CATEGORY_LAINNYA = 'lainnya';

    /**
     * Supported location categories for master wilayah/lokasi.
     *
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            self::CATEGORY_KELURAHAN => 'Kelurahan / Desa',
            self::CATEGORY_SEKOLAH => 'Sekolah / Kampus',
            self::CATEGORY_KANTOR => 'Kantor / Instansi',
            self::CATEGORY_PERUMAHAN => 'Perumahan / Cluster',
            self::CATEGORY_LAINNYA => 'Area Khusus / Lainnya',
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Normalize location code to uppercase trimmed string.
     */
    protected function code(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): ?string => $value !== null ? strtoupper(trim($value)) : null,
        );
    }

    /**
     * Human-readable category label.
     */
    public function categoryLabel(): string
    {
        return self::categoryOptions()[$this->category] ?? 'Kelurahan / Desa';
    }

    /**
     * Routers using this location as default.
     *
     * @return HasMany<Router, $this>
     */
    public function routers(): HasMany
    {
        return $this->hasMany(Router::class, 'default_kelurahan_id');
    }

    /**
     * Customer overrides linked to this location.
     *
     * @return HasMany<CustomerOverride, $this>
     */
    public function customerOverrides(): HasMany
    {
        return $this->hasMany(CustomerOverride::class);
    }

    /**
     * Customer snapshots linked to this location.
     *
     * @return HasMany<CustomerSnapshot, $this>
     */
    public function customerSnapshots(): HasMany
    {
        return $this->hasMany(CustomerSnapshot::class);
    }
}
