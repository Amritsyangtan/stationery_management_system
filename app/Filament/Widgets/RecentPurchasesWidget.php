<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Models\Purchase;
use App\Support\Money;
use App\Support\NepaliDate;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentPurchasesWidget extends TableWidget
{
    protected static ?int $sort = 6;

    protected int|string|array $columnSpan = 1;


    public static function canView(): bool
    {
        return UI::can('purchase.view');
    }

    public function table(Table $table): Table
    {
        return $table->heading('हालैका खरिद')->query(Purchase::query()->with('supplier')->latest('id'))
            ->paginated([5, 10])->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('purchase_no')->label('नं')->placeholder('Draft'),
                TextColumn::make('purchase_date')->label('मिति')->formatStateUsing(fn ($state) => NepaliDate::format($state)),
                TextColumn::make('supplier.name')->label('Supplier'),
                TextColumn::make('grand_total')->label('जम्मा')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, false, false)),
                TextColumn::make('status')->label('')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ]);
    }
}
