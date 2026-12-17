<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesReturnResource\Pages;
use App\Filament\Support\UI;
use App\Models\SalesReturn;
use App\Services\Sales\SalesReturnService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesReturnResource extends Resource
{
    protected static ?string $model = SalesReturn::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-arrow-uturn-left';

    protected static ?string $navigationLabel = 'बिक्री फिर्ता';

    protected static string|\UnitEnum|null $navigationGroup = 'बिक्री';

    protected static ?string $modelLabel = 'बिक्री फिर्ता';

    protected static ?string $pluralModelLabel = 'बिक्री फिर्ता (Sales Return)';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $n = SalesReturn::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'स्वीकृत गर्न बाँकी';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['sale.customer', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('return_no')->label('Return नं')->searchable(),
                UI::bsDate('return_date'),
                TextColumn::make('sale.invoice_no')->label('मूल Invoice')->searchable(),
                TextColumn::make('customer')->label('ग्राहक')->state(fn (SalesReturn $r) => $r->sale?->buyerName()),
                TextColumn::make('reason')->label('कारण')->limit(30),
                TextColumn::make('settlement')->label('मिलान')->formatStateUsing(fn ($state, SalesReturn $r) => $state === 'refund' ? 'फिर्ता (' . $r->refund_method . ')' : 'खातामा जम्मा'),
                UI::money('total', 'रकम'),
                TextColumn::make('creator.name')->label('बनाउने')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'बाँकी', 'approved' => 'स्वीकृत', 'rejected' => 'अस्वीकृत'])])
            ->recordActions([
                Action::make('approve')->label('स्वीकृत')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (SalesReturn $r) => $r->status === 'pending' && UI::can('sales_return.approve'))
                    ->requiresConfirmation()
                    ->action(fn (SalesReturn $r) => UI::run(fn () => app(SalesReturnService::class)->approve($r, auth()->user()), 'Return स्वीकृत — Stock र खाता मिलाइयो')),
                Action::make('reject')->label('अस्वीकृत')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (SalesReturn $r) => $r->status === 'pending' && UI::can('sales_return.approve'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])
                    ->action(fn (SalesReturn $r, array $data) => UI::run(fn () => app(SalesReturnService::class)->reject($r, $data['reason'], auth()->user()), 'अस्वीकृत गरियो')),
                Action::make('print')->label('Receipt')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (SalesReturn $r) => route('print.sales-return', [$r, 'thermal']))->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSalesReturns::route('/')];
    }
}
