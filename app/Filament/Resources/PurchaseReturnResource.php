<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseReturnResource\Pages;
use App\Filament\Support\UI;
use App\Models\PurchaseReturn;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseReturnResource extends Resource
{
    protected static ?string $model = PurchaseReturn::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-arrow-uturn-right';

    protected static ?string $navigationLabel = 'खरिद फिर्ता';

    protected static string|\UnitEnum|null $navigationGroup = 'खरिद';

    protected static ?string $modelLabel = 'खरिद फिर्ता';

    protected static ?string $pluralModelLabel = 'खरिद फिर्ता (Purchase Return)';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['purchase', 'supplier', 'items.product']))
            ->defaultSort('id', 'desc')
            ->description('नयाँ फिर्ता: खरिद (Purchase) list मा "फिर्ता" बटन थिच्नुहोस्।')
            ->columns([
                TextColumn::make('return_no')->label('Return नं')->searchable(),
                UI::bsDate('return_date'),
                TextColumn::make('purchase.purchase_no')->label('Purchase'),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('items_list')->label('सामान')->state(fn (PurchaseReturn $r) => $r->items->map(fn ($i) => $i->product->name . ' × ' . (float) $i->qty)->implode(', '))->wrap(),
                TextColumn::make('reason')->label('कारण')->limit(30),
                TextColumn::make('settlement')->label('मिलान')->formatStateUsing(fn ($state) => $state === 'refund' ? 'रकम फिर्ता' : 'बाँकीमा मिलान'),
                UI::money('total', 'रकम'),
            ])
            ->filters([SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPurchaseReturns::route('/')];
    }
}
