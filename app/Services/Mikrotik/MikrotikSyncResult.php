<?php

namespace App\Services\Mikrotik;

use App\Models\SyncBatch;

class MikrotikSyncResult
{
    public function __construct(
        public readonly SyncBatch $batch,
        public readonly int $migratedOverridesCount = 0,
    ) {}
}
