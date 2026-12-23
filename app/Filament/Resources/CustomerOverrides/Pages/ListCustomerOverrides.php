<?php

namespace App\Filament\Resources\CustomerOverrides\Pages;

use App\Filament\Resources\CustomerOverrides\CustomerOverrideResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCustomerOverrides extends ListRecords
{
    protected static string $resource = CustomerOverrideResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
