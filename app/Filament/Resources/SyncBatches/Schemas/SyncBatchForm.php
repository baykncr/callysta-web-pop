<?php

namespace App\Filament\Resources\SyncBatches\Schemas;

use Filament\Schemas\Schema;

class SyncBatchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }
}
