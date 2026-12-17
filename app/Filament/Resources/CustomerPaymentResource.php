<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerPaymentResource\Pages;
use App\Filament\Support\UI;
use App\Models\CustomerPayment;
use App\Services\Payment\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerPaymentResource extends Resource
{
    protected static ?string $model = CustomerPayment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-banknotes';

    protected static ?string $navigationLabel = 'ग्राहक असुली';

    protected static string|\UnitEnum|null $navigationGroup = 'हिसाब';

    protected static ?string $modelLabel = 'ग्राहक असुली';

    protected static ?string $pluralModelLabel = 'ग्राहक असुली (Collection)';

    protected static ?int $navigationSort = 50;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer.group'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('receipt_no')->label('Receipt नं')->searchable(),
                UI::bsDate('payment_date'),
                TextColumn::make('customer.name')->label('ग्राहक')->searchable()->description(fn (CustomerPayment $p) => $p->customer?->group?->name_np),
                TextColumn::make('method')->label('माध्यम')->badge(),
                TextColumn::make('reference')->label('Reference')->toggleable(),
                UI::money('amount', 'रकम'),
                TextColumn::make('reversed_at')->label('Status')->badge()
                    ->state(fn (CustomerPayment $p) => $p->reversed_at ? 'उल्टाइएको' : 'मान्य')
                    ->color(fn (CustomerPayment $p) => $p->reversed_at ? 'danger' : 'success'),
            ])
            ->filters([
                SelectFilter::make('method')->label('माध्यम')->options(UI::methods()),
                TernaryFilter::make('reversed_at')->label('उल्टाइएको')->nullable(),
            ])
            ->recordActions([
                Action::make('print')->label('Receipt')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (CustomerPayment $p) => route('print.payment', [$p, 'thermal']))->openUrlInNewTab(),
                Action::make('reverse')->label('उल्टाउने')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (CustomerPayment $p) => ! $p->reversed_at && UI::can('customer_payment.reverse'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])->requiresConfirmation()
                    ->action(fn (CustomerPayment $p, array $data) => UI::run(fn () => app(PaymentService::class)->reverseCustomerPayment($p, $data['reason'], auth()->user()), 'असुली उल्टाइयो')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCustomerPayments::route('/')];
    }
}
