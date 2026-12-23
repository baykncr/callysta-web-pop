<?php

namespace App\Services\Mikrotik;

use App\Models\CustomerOverride;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use Illuminate\Support\Facades\DB;

class CustomerOverrideService
{
    /**
     * Save or update a local override from a snapshot record and immediately reflect it
     * on the snapshot (including auto-generating the standard suggested username).
     *
     * @param  array{display_name?: ?string, rt?: ?string, rw?: ?string, kelurahan_id?: ?int, notes?: ?string, is_verified?: bool}  $data
     */
    public function applyQuickOverride(
        CustomerSnapshot $snapshot,
        array $data,
        ?int $userId = null,
    ): CustomerOverride {
        $parser = PppoeUsernameParser::fromDatabase();

        $displayName = isset($data['display_name']) && trim((string) $data['display_name']) !== ''
            ? trim((string) $data['display_name'])
            : ($snapshot->final_name ?: $snapshot->pppoe_username);

        $rt = PppoeUsernameParser::normalizeRtRw($data['rt'] ?? null);
        $rw = PppoeUsernameParser::normalizeRtRw($data['rw'] ?? null);
        $kelurahanId = isset($data['kelurahan_id']) && filled($data['kelurahan_id'])
            ? (int) $data['kelurahan_id']
            : null;

        $kelurahanCode = $kelurahanId !== null
            ? Kelurahan::query()->whereKey($kelurahanId)->value('code')
            : null;

        $suggestedUsername = $parser->generateSuggestedUsername(
            $displayName,
            $rt,
            $rw,
            is_string($kelurahanCode) ? $kelurahanCode : null,
        );

        return DB::transaction(function () use (
            $snapshot,
            $displayName,
            $rt,
            $rw,
            $kelurahanId,
            $suggestedUsername,
            $data,
            $userId,
        ): CustomerOverride {
            $override = CustomerOverride::query()->updateOrCreate(
                [
                    'router_id' => $snapshot->router_id,
                    'pppoe_username' => $snapshot->pppoe_username,
                ],
                [
                    'caller_id' => MikrotikSyncService::normalizeCallerId($snapshot->caller_id),
                    'display_name' => $displayName,
                    'rt' => $rt,
                    'rw' => $rw,
                    'kelurahan_id' => $kelurahanId,
                    'suggested_username' => $suggestedUsername,
                    'is_verified' => (bool) ($data['is_verified'] ?? true),
                    'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                        ? trim((string) $data['notes'])
                        : null,
                    'updated_by' => $userId,
                    'migrated_to_username' => null,
                    'migrated_at' => null,
                ],
            );

            $snapshot->forceFill([
                'customer_override_id' => $override->id,
                'kelurahan_id' => $kelurahanId ?? $snapshot->kelurahan_id,
                'final_name' => $displayName,
                'final_rt' => $rt,
                'final_rw' => $rw,
                'suggested_username' => $snapshot->is_standard_format ? null : $suggestedUsername,
                'is_overridden' => true,
            ])->save();

            return $override;
        });
    }
}
