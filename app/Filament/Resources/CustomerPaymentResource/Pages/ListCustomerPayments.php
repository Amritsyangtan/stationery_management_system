<?php

namespace App\Filament\Resources\CustomerPaymentResource\Pages;

use App\Filament\Resources\CustomerPaymentResource;
use App\Filament\Support\UI;
use App\Models\Customer;
use App\Services\Payment\PaymentService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Set;

class ListCustomerPayments extends ListRecords
{
    protected static string $resource = CustomerPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('collect')->label('नयाँ असुली')->icon('heroicon-o-plus')
                ->visible(fn () => UI::can('customer_payment.create'))
                ->schema([
                    Select::make('customer_id')->label('ग्राहक')->required()->searchable()->live()
                        ->getSearchResultsUsing(fn (string $search) => Customer::query()->with('group')
                            ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('code', $search))
                            ->limit(30)->get()->mapWithKeys(fn ($c) => [$c->id => $c->displayName() . ' — बाँकी ' . Money::format($c->current_balance)]))
                        ->getOptionLabelUsing(fn ($value) => Customer::find($value)?->displayName())
                        ->afterStateUpdated(fn ($state, Set $set) => $set('amount', max(0, (float) Customer::find($state)?->current_balance))),
                    TextInput::make('amount')->label('रकम')->numeric()->required()->minValue(0.01),
                    Select::make('method')->label('माध्यम')->options(UI::methods())->default('cash')->required(),
                    UI::datePicker('payment_date')->required()->maxDate(now()),
                    TextInput::make('reference')->label('Reference'),
                    TextInput::make('notes')->label('कैफियत'),
                ])
                ->action(function (array $data) {
                    $p = UI::run(fn () => app(PaymentService::class)->collect(Customer::findOrFail($data['customer_id']), $data['amount'], $data['method'], $data['payment_date'], $data['reference'] ?? null, $data['notes'] ?? null, auth()->user()), 'असुली सफल');
                    if ($p) {
                        $this->js("window.open('" . route('print.payment', [$p->id, 'thermal']) . "', '_blank')");
                    }
                }),
        ];
    }
}
