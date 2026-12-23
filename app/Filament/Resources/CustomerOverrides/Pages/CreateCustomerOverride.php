<?php

namespace App\Filament\Resources\CustomerOverrides\Pages;

use App\Filament\Resources\CustomerOverrides\CustomerOverrideResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomerOverride extends CreateRecord
{
    protected static string $resource = CustomerOverrideResource::class;
}
