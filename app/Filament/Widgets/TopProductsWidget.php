<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Models\Product;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

/** यो महिनाका धेरै बिक्री भएका सामान */
class TopProductsWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 1;


    public static function canView(): bool
    {
        return UI::can('report.sales');
    }

    public function table(Table $table): Table
    {
        $sub = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')->where('sales.sale_date', '>=', now()->startOfMonth())
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id, SUM(sale_items.base_qty) sold_qty, SUM(sale_items.line_total) sold_amount');

        return $table
            ->heading('यो महिना धेरै बिक्री भएका सामान')
            ->query(Product::query()->with('units.unit')->joinSub($sub, 't', 't.product_id', '=', 'products.id')
                ->select('products.*', 't.sold_qty', 't.sold_amount')->orderByDesc('t.sold_amount'))
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('name')->label('सामान'),
                TextColumn::make('sold_qty')->label('मात्रा')->formatStateUsing(fn ($state, Product $p) => app(\App\Services\Inventory\UnitConverter::class)->breakdown($p, $state)),
                TextColumn::make('sold_amount')->label('रकम')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state, false, false)),
            ]);
    }
}
