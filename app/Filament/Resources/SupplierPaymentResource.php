<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierPaymentResource\Pages;
use App\Filament\Support\UI;
use App\Models\SupplierPayment;
use App\Services\Payment\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplierPaymentResource extends Resource
{
    protected static ?string $model = SupplierPayment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-credit-card';

    protected static ?string $navigationLabel = 'Supplier भुक्तानी';

    protected static string|\UnitEnum|null $navigationGroup = 'हिसाब';

    protected static ?string $modelLabel = 'Supplier भुक्तानी';

    protected static ?string $pluralModelLabel = 'Supplier भुक्तानी';

    protected static ?int $navigationSort = 51;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'purchase']))
            ->defaultSort('id', 'desc')
            ->description('नयाँ भुक्तानी: Suppliers list मा "भुक्तानी" बटन।')
            ->columns([
                TextColumn::make('payment_no')->label('भुक्तानी नं')->searchable(),
                UI::bsDate('payment_date'),
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('purchase.purchase_no')->label('Purchase')->placeholder('-'),
                TextColumn::make('method')->label('माध्यम')->badge(),
                TextColumn::make('reference')->label('Reference')->toggleable(),
                UI::money('amount', 'रकम'),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (SupplierPayment $p) => $p->reversed_at ? 'उल्टाइएको' : 'मान्य')
                    ->color(fn (SupplierPayment $p) => $p->reversed_at ? 'danger' : 'success'),
            ])
            ->filters([SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')])
            ->recordActions([
                Action::make('reverse')->label('उल्टाउने')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (SupplierPayment $p) => ! $p->reversed_at && UI::can('supplier_payment.reverse'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])->requiresConfirmation()
                    ->action(fn (SupplierPayment $p, array $data) => UI::run(fn () => app(PaymentService::class)->reverseSupplierPayment($p, $data['reason'], auth()->user()), 'भुक्तानी उल्टाइयो')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSupplierPayments::route('/')];
    }
}
