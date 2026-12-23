<?php

namespace App\Services\Export;

use App\Models\CustomerSnapshot;

class CustomerExportColumns
{
    public const PRESET_PENARIK_UANG = 'penarik_uang';

    public const PRESET_REKAP_ADMIN = 'rekap_admin';

    public const PRESET_TEKNIS = 'teknis';

    /**
     * All selectable export columns with Indonesian display labels.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'final_name' => 'Nama Pelanggan',
            'rt_rw' => 'RT / RW',
            'kelurahan' => 'Kelurahan',
            'router' => 'POP',
            'pppoe_username' => 'Username PPPoE',
            'profile' => 'Paket / Profil',
            'remote_address' => 'IP Address',
            'caller_id' => 'MAC / Caller-ID',
            'is_online' => 'Status Online',
            'uptime' => 'Uptime',
            'format_status' => 'Format Penamaan',
            'suggested_username' => 'Saran Username Baru',
            'notes' => 'Catatan Override',
        ];
    }

    /**
     * Preset definitions for quick column selection.
     *
     * @return array<string, array{label: string, description: string, columns: list<string>}>
     */
    public static function presets(): array
    {
        return [
            self::PRESET_PENARIK_UANG => [
                'label' => 'Penarik Uang (Cuma Nama)',
                'description' => 'Hanya Nama Pelanggan — ringkas & siap kirim ke penarik iuran.',
                'columns' => [
                    'final_name',
                ],
            ],
            self::PRESET_REKAP_ADMIN => [
                'label' => 'Rekap Admin',
                'description' => 'Nama, RT/RW, Kelurahan, POP, Paket/Profil, dan Status Online.',
                'columns' => [
                    'final_name',
                    'rt_rw',
                    'kelurahan',
                    'router',
                    'profile',
                    'is_online',
                ],
            ],
            self::PRESET_TEKNIS => [
                'label' => 'Teknis / NOC',
                'description' => 'Lengkap dengan Username PPPoE, IP, MAC, Uptime, Status Format, dan Saran Username.',
                'columns' => [
                    'pppoe_username',
                    'final_name',
                    'rt_rw',
                    'kelurahan',
                    'router',
                    'remote_address',
                    'caller_id',
                    'profile',
                    'is_online',
                    'uptime',
                    'format_status',
                    'suggested_username',
                ],
            ],
        ];
    }

    /**
     * Return columns for a preset key (defaults to Penarik Uang).
     *
     * @return list<string>
     */
    public static function columnsForPreset(string $preset): array
    {
        $presets = self::presets();

        return $presets[$preset]['columns'] ?? $presets[self::PRESET_PENARIK_UANG]['columns'];
    }

    /**
     * Filter and preserve valid selected columns in canonical order.
     *
     * @param  array<int, string>  $selected
     * @return list<string>
     */
    public static function sanitizeColumns(array $selected): array
    {
        $valid = array_keys(self::options());
        $filtered = array_values(array_intersect($valid, $selected));

        return $filtered !== [] ? $filtered : ['final_name'];
    }

    /**
     * Extract a formatted string value for a given column key from a CustomerSnapshot.
     */
    public static function extractValue(CustomerSnapshot $snapshot, string $column): string
    {
        return match ($column) {
            'final_name' => (string) ($snapshot->final_name ?: $snapshot->pppoe_username),
            'rt_rw' => $snapshot->rtRwLabel() ?? '-',
            'kelurahan' => $snapshot->kelurahan?->name ?? '-',
            'router' => $snapshot->router?->area_code ?? '-',
            'pppoe_username' => $snapshot->pppoe_username,
            'profile' => $snapshot->profile ?? '-',
            'remote_address' => $snapshot->remote_address ?? '-',
            'caller_id' => $snapshot->caller_id ?? '-',
            'is_online' => $snapshot->is_online ? 'Online' : 'Offline',
            'uptime' => $snapshot->uptime ?? '-',
            'format_status' => $snapshot->is_standard_format ? 'Standar' : 'Belum Standar',
            'suggested_username' => $snapshot->suggested_username ?? '-',
            'notes' => $snapshot->customerOverride?->notes ?? '-',
            default => '-',
        };
    }

    /**
     * Recommended Excel column widths per column key.
     */
    public static function excelWidth(string $column): float
    {
        return match ($column) {
            'final_name' => 26.0,
            'rt_rw' => 14.0,
            'kelurahan' => 20.0,
            'router' => 14.0,
            'pppoe_username' => 24.0,
            'profile' => 18.0,
            'remote_address' => 16.0,
            'caller_id' => 20.0,
            'is_online' => 13.0,
            'uptime' => 15.0,
            'format_status' => 16.0,
            'suggested_username' => 24.0,
            'notes' => 28.0,
            default => 16.0,
        };
    }
}
