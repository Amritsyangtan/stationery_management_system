<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Resources\SupplierResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplier extends CreateRecord
{
    protected static string $resource = SupplierResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['code'] = app(\App\Services\Numbering\DocumentNumberService::class)->next('supplier');
        return $data;
    }

    protected function afterCreate(): void
    {
        app(\App\Services\Inventory\OpeningBalanceService::class)->postSupplier($this->record);
    }
}
