<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchase extends CreateRecord
{
    protected static string $resource = PurchaseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['status'] = 'draft';
        return $data;
    }

    protected function afterCreate(): void
    {
        \App\Filament\Support\UI::run(fn () => app(\App\Services\Purchase\PurchaseService::class)->recalculate($this->record));
    }
}
