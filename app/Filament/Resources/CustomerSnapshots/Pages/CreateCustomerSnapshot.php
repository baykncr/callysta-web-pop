<?php

namespace App\Filament\Resources\CustomerSnapshots\Pages;

use App\Filament\Resources\CustomerSnapshots\CustomerSnapshotResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomerSnapshot extends CreateRecord
{
    protected static string $resource = CustomerSnapshotResource::class;
}
