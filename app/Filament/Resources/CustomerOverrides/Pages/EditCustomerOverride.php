<?php

namespace App\Filament\Resources\CustomerOverrides\Pages;

use App\Filament\Resources\CustomerOverrides\CustomerOverrideResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomerOverride extends EditRecord
{
    protected static string $resource = CustomerOverrideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
