<?php

namespace App\Filament\Resources\StockAdjustmentResource\Pages;

use App\Filament\Resources\StockAdjustmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStockAdjustment extends CreateRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['status'] = 'pending';
        $data['adjustment_no'] = app(\App\Services\Numbering\DocumentNumberService::class)->next('stock_adjustment', $data['adjustment_date'] ?? now());
        return $data;
    }

    protected function afterCreate(): void
    {

    }
}
