<?php

namespace App\Filament\Resources\CustomerResource\Pages;

use App\Filament\Resources\CustomerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['code'] = app(\App\Services\Numbering\DocumentNumberService::class)->next('customer');
        return $data;
    }

    protected function afterCreate(): void
    {
        app(\App\Services\Inventory\OpeningBalanceService::class)->postCustomer($this->record);
    }
}
