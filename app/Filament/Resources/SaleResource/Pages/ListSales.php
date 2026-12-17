<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Actions\Action;

class ListSales extends ListRecords
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('pos')->label('नयाँ बिक्री (POS)')->icon('heroicon-o-shopping-cart')->url(\App\Filament\Pages\Pos::getUrl())->visible(fn () => \App\Filament\Support\UI::can('pos.access'))];
    }
}
