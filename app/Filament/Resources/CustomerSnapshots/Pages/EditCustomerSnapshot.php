<?php

namespace App\Filament\Resources\CustomerSnapshots\Pages;

use App\Filament\Resources\CustomerSnapshots\CustomerSnapshotResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomerSnapshot extends EditRecord
{
    protected static string $resource = CustomerSnapshotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
