<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Services\Product\ProductService;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function afterSave(): void
    {
        app(ProductService::class)->afterSave($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
