<?php

namespace App\Filament\Widgets;

use App\Models\Product;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class StockAlertsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 1;


    public function table(Table $table): Table
    {
        return $table
            ->heading('Stock Alert (कम / सकिएको)')
            ->query(Product::query()->with(['units.unit'])->where('is_active', true)->whereColumn('current_stock', '<=', 'min_stock')->orderBy('current_stock'))
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('name')->label('सामान')->searchable(),
                TextColumn::make('stock')->label('Stock')->state(fn (Product $p) => $p->stockBreakdown())->badge()
                    ->color(fn (Product $p) => Money::cmp($p->current_stock, 0) <= 0 ? 'danger' : 'warning'),
                TextColumn::make('min_stock')->label('न्यूनतम')->formatStateUsing(fn ($state) => (float) $state),
            ]);
    }
}
