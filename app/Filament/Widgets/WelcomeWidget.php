<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Models\Setting;
use App\Support\NepaliDate;
use Filament\Widgets\Widget;

/**
 * Dashboard को माथि: अभिवादन, आजको BS मिति र छिटो काम गर्ने बटन।
 */
class WelcomeWidget extends Widget
{
    protected string $view = 'filament.widgets.welcome';

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $hour = (int) now()->format('H');
        $greet = $hour < 12 ? 'शुभ बिहानी' : ($hour < 17 ? 'शुभ दिन' : 'शुभ सन्ध्या');

        $links = array_values(array_filter([
            UI::can('pos.access') ? ['🛒', 'नयाँ बिक्री (POS)', \App\Filament\Pages\Pos::getUrl(), 'primary'] : null,
            UI::can('purchase.create') ? ['📦', 'नयाँ खरिद', \App\Filament\Resources\PurchaseResource::getUrl('create'), null] : null,
            UI::can('customer_payment.create') ? ['💰', 'उधारो असुली', \App\Filament\Resources\CustomerPaymentResource::getUrl(), null] : null,
            UI::can('product.create') ? ['➕', 'सामान थप्ने', \App\Filament\Resources\ProductResource::getUrl('create'), null] : null,
            UI::can('expense.create') ? ['🧾', 'खर्च लेख्ने', \App\Filament\Resources\ExpenseResource::getUrl(), null] : null,
            \App\Filament\Pages\Reports::canAccess() ? ['📊', 'Report', \App\Filament\Pages\Reports::getUrl(), null] : null,
        ]));

        return [
            'greet' => $greet,
            'name' => auth()->user()?->name,
            'shop' => Setting::get('shop_name_np') ?: Setting::get('shop_name'),
            'date' => NepaliDate::format(today(), true, true),
            'day' => ['आइतबार', 'सोमबार', 'मंगलबार', 'बुधबार', 'बिहीबार', 'शुक्रबार', 'शनिबार'][(int) today()->dayOfWeek],
            'links' => $links,
        ];
    }
}
