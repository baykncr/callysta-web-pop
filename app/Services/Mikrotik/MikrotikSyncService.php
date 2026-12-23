<?php

namespace App\Services\Mikrotik;

use App\Models\CustomerOverride;
use App\Models\CustomerSnapshot;
use App\Models\Kelurahan;
use App\Models\Router;
use App\Models\SyncBatch;
use App\Services\Notifications\TelegramNotifierService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class MikrotikSyncService
{
    public function __construct(
        private readonly MikrotikRestClient $client,
        private readonly TelegramNotifierService $telegramNotifier,
    ) {}

    /**
     * Pull /rest/ppp/secret and /rest/ppp/active from MikroTik, parse usernames, apply overrides,
     * detect caller_id migrations, and store a new SyncBatch + CustomerSnapshots.
     */
    public function syncRouter(
        Router $router,
        ?int $triggeredBy = null,
        string $source = 'manual',
        ?string $periodMonth = null,
    ): MikrotikSyncResult {
        $startedAt = now();
        $startMicro = microtime(true);

        $batch = SyncBatch::query()->create([
            'router_id' => $router->id,
            'triggered_by' => $triggeredBy,
            'period_month' => $periodMonth ?? $startedAt->format('Y-m'),
            'source' => $source,
            'status' => 'running',
            'started_at' => $startedAt,
        ]);

        try {
            $secretsRaw = $this->client->fetchPppSecrets($router);
            $activeRaw = $this->client->fetchPppActive($router);

            $secrets = $this->filterPppoeSecrets($secretsRaw);
            $activeMap = $this->indexActiveSessions($activeRaw);

            /** @var Collection<int, Kelurahan> $activeKelurahans */
            $activeKelurahans = Kelurahan::query()->where('is_active', true)->get();
            $kelurahanById = $activeKelurahans->keyBy('id');
            $parser = new PppoeUsernameParser($activeKelurahans);
            $defaultKelurahan = $router->default_kelurahan_id
                ? $kelurahanById->get($router->default_kelurahan_id)
                : null;

            $overrides = CustomerOverride::query()
                ->where('router_id', $router->id)
                ->whereNull('migrated_at')
                ->get();

            $overridesByUsername = $overrides->keyBy('pppoe_username');
            $overridesByCallerId = $overrides
                ->filter(static fn (CustomerOverride $override): bool => filled($override->caller_id))
                ->groupBy(static fn (CustomerOverride $override): string => self::normalizeCallerId((string) $override->caller_id));

            $currentUsernames = array_fill_keys(
                array_map(static fn (array $secret): string => trim((string) ($secret['name'] ?? '')), $secrets),
                true,
            );

            $now = now();
            $snapshotRows = [];
            $totalActive = 0;
            $totalStandard = 0;
            $totalNonStandard = 0;
            $migratedOverridesCount = 0;
            $seenUsernames = [];

            DB::transaction(function () use (
                $secrets,
                $activeMap,
                $parser,
                $defaultKelurahan,
                $kelurahanById,
                $overridesByUsername,
                $overridesByCallerId,
                $currentUsernames,
                $router,
                $batch,
                $now,
                $startMicro,
                &$snapshotRows,
                &$totalActive,
                &$totalStandard,
                &$totalNonStandard,
                &$migratedOverridesCount,
                &$seenUsernames,
            ): void {
                foreach ($secrets as $secret) {
                    $username = trim((string) ($secret['name'] ?? ''));
                    if ($username === '' || isset($seenUsernames[$username])) {
                        continue;
                    }
                    $seenUsernames[$username] = true;

                    $active = $activeMap[$username] ?? null;
                    $isOnline = $active !== null;
                    if ($isOnline) {
                        $totalActive++;
                    }

                    $callerId = self::normalizeCallerId(
                        (string) ($active['caller-id'] ?? $secret['caller-id'] ?? '')
                    );

                    $remoteAddress = trim((string) ($active['address'] ?? $secret['remote-address'] ?? ''));
                    $uptime = isset($active['uptime']) ? trim((string) $active['uptime']) : null;
                    $isDisabled = self::parseRouterOsBool($secret['disabled'] ?? false);
                    $comment = isset($secret['comment']) && trim((string) $secret['comment']) !== ''
                        ? trim((string) $secret['comment'])
                        : null;

                    // Detect username migration via caller_id (MAC address):
                    // If an unmigrated override shares this caller_id and its old username no longer exists on MikroTik,
                    // mark that override as migrated to this new username.
                    if ($callerId !== null && $overridesByCallerId->has($callerId)) {
                        /** @var Collection<int, CustomerOverride> $matchingByMac */
                        $matchingByMac = $overridesByCallerId->get($callerId);
                        foreach ($matchingByMac as $candidateOverride) {
                            if (
                                $candidateOverride->migrated_at === null
                                && $candidateOverride->pppoe_username !== $username
                                && ! isset($currentUsernames[$candidateOverride->pppoe_username])
                            ) {
                                $candidateOverride->forceFill([
                                    'migrated_to_username' => $username,
                                    'migrated_at' => $now,
                                ])->save();
                                $migratedOverridesCount++;
                            }
                        }
                    }

                    $parse = $parser->parse($username, $defaultKelurahan);

                    if ($parse->isStandardFormat) {
                        $totalStandard++;
                    } else {
                        $totalNonStandard++;
                    }

                    /** @var ?CustomerOverride $override */
                    $override = $overridesByUsername->get($username);

                    // Backfill caller_id on existing override when MikroTik reports it.
                    if ($override !== null && blank($override->caller_id) && $callerId !== null) {
                        $override->forceFill(['caller_id' => $callerId])->save();
                    }

                    $finalName = $override?->display_name ?: ($parse->parsedName ?: $username);
                    $finalRt = $override?->rt ?: $parse->parsedRt;
                    $finalRw = $override?->rw ?: $parse->parsedRw;
                    $finalKelurahanId = $override?->kelurahan_id ?? $parse->kelurahanId ?? $defaultKelurahan?->id;

                    $finalKelurahanCode = $finalKelurahanId !== null
                        ? $kelurahanById->get($finalKelurahanId)?->code
                        : $parse->parsedKelurahanCode;

                    $suggestedUsername = null;
                    if (! $parse->isStandardFormat) {
                        $suggestedUsername = $parser->generateSuggestedUsername(
                            $finalName,
                            $finalRt,
                            $finalRw,
                            $finalKelurahanCode,
                        ) ?? $override?->suggested_username ?? $parse->suggestedUsername;
                    }

                    $snapshotRows[] = [
                        'sync_batch_id' => $batch->id,
                        'router_id' => $router->id,
                        'customer_override_id' => $override?->id,
                        'kelurahan_id' => $finalKelurahanId,
                        'mikrotik_id' => isset($secret['.id']) ? (string) $secret['.id'] : null,
                        'pppoe_username' => $username,
                        'service' => isset($secret['service']) && trim((string) $secret['service']) !== ''
                            ? trim((string) $secret['service'])
                            : 'pppoe',
                        'profile' => isset($secret['profile']) && trim((string) $secret['profile']) !== ''
                            ? trim((string) $secret['profile'])
                            : null,
                        'remote_address' => $remoteAddress !== '' ? $remoteAddress : null,
                        'caller_id' => $callerId,
                        'is_online' => $isOnline,
                        'is_disabled' => $isDisabled,
                        'uptime' => $uptime !== '' ? $uptime : null,
                        'mikrotik_comment' => $comment,
                        'parsed_name' => $parse->parsedName,
                        'parsed_rt' => $parse->parsedRt,
                        'parsed_rw' => $parse->parsedRw,
                        'parsed_kelurahan_code' => $parse->parsedKelurahanCode,
                        'is_standard_format' => $parse->isStandardFormat,
                        'parse_issue' => $parse->parseIssue,
                        'suggested_username' => $suggestedUsername,
                        'final_name' => $finalName,
                        'final_rt' => $finalRt,
                        'final_rw' => $finalRw,
                        'is_overridden' => $override !== null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                foreach (array_chunk($snapshotRows, 250) as $chunk) {
                    CustomerSnapshot::query()->insert($chunk);
                }

                $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

                $batch->forceFill([
                    'status' => 'success',
                    'total_secrets' => count($snapshotRows),
                    'total_active' => $totalActive,
                    'total_standard' => $totalStandard,
                    'total_non_standard' => $totalNonStandard,
                    'finished_at' => now(),
                    'duration_ms' => $durationMs,
                ])->save();

                $router->forceFill([
                    'last_synced_at' => now(),
                ])->save();
            });

            Cache::forget('callysta:audit_badge_count');

            $syncResult = new MikrotikSyncResult(
                batch: $batch->fresh(['router']),
                migratedOverridesCount: $migratedOverridesCount,
            );

            $this->telegramNotifier->notifySyncCompleted($syncResult);

            return $syncResult;
        } catch (Throwable $exception) {
            $durationMs = (int) round((microtime(true) - $startMicro) * 1000);

            $batch->forceFill([
                'status' => 'failed',
                'finished_at' => now(),
                'duration_ms' => $durationMs,
                'error_message' => $exception->getMessage(),
            ])->save();

            $this->telegramNotifier->notifySyncFailed($router, $batch->fresh(), $exception->getMessage());

            throw $exception;
        }
    }

    /**
     * Filter PPP secrets to PPPoE/any customer accounts (excluding dedicated VPN protocols like L2TP/OVPN).
     *
     * @param  array<int, array<string, mixed>>  $secrets
     * @return array<int, array<string, mixed>>
     */
    private function filterPppoeSecrets(array $secrets): array
    {
        return array_values(array_filter($secrets, static function (array $secret): bool {
            $service = strtolower(trim((string) ($secret['service'] ?? 'any')));

            return in_array($service, ['pppoe', 'any', ''], true);
        }));
    }

    /**
     * Index active PPP sessions by username.
     *
     * @param  array<int, array<string, mixed>>  $activeSessions
     * @return array<string, array<string, mixed>>
     */
    private function indexActiveSessions(array $activeSessions): array
    {
        $indexed = [];
        foreach ($activeSessions as $session) {
            $name = trim((string) ($session['name'] ?? ''));
            if ($name !== '') {
                $indexed[$name] = $session;
            }
        }

        return $indexed;
    }

    /**
     * Normalize MAC / caller-id to uppercase trimmed string or null.
     */
    public static function normalizeCallerId(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = strtoupper(trim($value));

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Parse RouterOS boolean representation ("true", "yes", true, 1).
     */
    private static function parseRouterOsBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['true', 'yes', '1'], true);
        }

        return false;
    }
}
