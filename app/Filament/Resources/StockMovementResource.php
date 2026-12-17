<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockMovementResource\Pages;
use App\Filament\Support\UI;
use App\Models\StockMovement;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-arrows-right-left';

    protected static ?string $navigationLabel = 'Stock Ledger';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Stock चाल';

    protected static ?string $pluralModelLabel = 'Stock Ledger (सबै चाल)';

    protected static ?int $navigationSort = 12;

    public const TYPES = [
        'opening' => 'Opening', 'purchase' => 'खरिद', 'purchase_cancel' => 'खरिद Cancel', 'purchase_return' => 'खरिद फिर्ता',
        'sale' => 'बिक्री', 'sale_cancel' => 'बिक्री Cancel', 'sale_return' => 'बिक्री फिर्ता', 'adjust_in' => 'Adjustment (+)',
        'adjust_out' => 'Adjustment (−)', 'damage' => 'बिग्रिएको', 'lost' => 'हराएको',
    ];

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('movement_date')->label('मिति')->sortable()->formatStateUsing(fn ($state) => \App\Support\NepaliDate::format($state) . ' ' . $state->format('H:i')),
                TextColumn::make('product.name')->label('सामान')->searchable(),
                TextColumn::make('type')->label('प्रकार')->badge()->formatStateUsing(fn ($state) => self::TYPES[$state] ?? $state)
                    ->color(fn (StockMovement $m) => (float) $m->qty_in > 0 ? 'success' : 'danger'),
                TextColumn::make('qty_in')->label('आएको')->formatStateUsing(fn ($state) => (float) $state ?: ''),
                TextColumn::make('qty_out')->label('गएको')->formatStateUsing(fn ($state) => (float) $state ?: ''),
                TextColumn::make('balance_after')->label('मौज्दात')->formatStateUsing(fn ($state) => (float) $state),
                TextColumn::make('unit_cost')->label('लागत')->visible(fn () => UI::can('product.view_cost'))->formatStateUsing(fn ($state) => number_format((float) $state, 2)),
                TextColumn::make('note')->label('विवरण')->limit(30),
                TextColumn::make('user.name')->label('प्रयोगकर्ता')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('प्रकार')->options(self::TYPES),
                SelectFilter::make('product_id')->label('सामान')->relationship('product', 'name')->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
