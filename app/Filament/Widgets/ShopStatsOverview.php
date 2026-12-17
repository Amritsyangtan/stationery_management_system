<?php

namespace App\Filament\Widgets;

use App\Filament\Support\UI;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\Supplier;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard का अंक — सबै वास्तविक record बाट।
 */
class ShopStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;


    protected function getStats(): array
    {
        $today = today();
        $salesToday = Sale::query()->where('status', 'completed')->whereDate('sale_date', $today);
        $sales = (clone $salesToday)->sum('grand_total');
        $bills = (clone $salesToday)->count();
        $cashIn = (clone $salesToday)->sum('paid_amount');
        $credit = (clone $salesToday)->sum('due_amount');

        $stats = [
            Stat::make('आजको बिक्री', Money::format($sales))->description("{$bills} बिल · नगद/Bank " . Money::format($cashIn, false, false) . ' · उधारो ' . Money::format($credit, false, false))
                ->descriptionIcon('heroicon-o-shopping-cart')->color('primary')
                ->chart($this->last7Days()),
        ];

        if (UI::can('dashboard.financial')) {
            $net = Sale::query()->where('status', 'completed')->whereDate('sale_date', $today)->selectRaw('COALESCE(SUM(grand_total - vat_amount - total_cost),0) p')->value('p');
            $ret = SalesReturn::query()->where('status', 'approved')->whereDate('return_date', $today)->selectRaw('COALESCE(SUM(amount_excl_vat - cost_restocked),0) r')->value('r');
            $exp = Expense::query()->where('status', 'approved')->whereDate('expense_date', $today)->sum('amount');
            $purchase = Purchase::query()->where('status', 'confirmed')->whereDate('purchase_date', $today)->sum('grand_total');

            $stats[] = Stat::make('आजको कुल नाफा', Money::format(Money::sub($net, $ret)))->description('बिक्री − लागत − फिर्ता (खर्च अघि)')->color('success')->descriptionIcon('heroicon-o-arrow-trending-up');
            $stats[] = Stat::make('आजको खरिद', Money::format($purchase))->color('gray')->descriptionIcon('heroicon-o-shopping-bag');
            $stats[] = Stat::make('आजको खर्च', Money::format($exp))->color('warning')->descriptionIcon('heroicon-o-receipt-refund');
            $stats[] = Stat::make('ग्राहकबाट लिन बाँकी', Money::format(Customer::query()->where('current_balance', '>', 0)->sum('current_balance')))
                ->description(Customer::query()->where('current_balance', '>', 0)->count() . ' ग्राहक')->color('danger')->descriptionIcon('heroicon-o-user-group');
            $stats[] = Stat::make('Supplier लाई तिर्न बाँकी', Money::format(Supplier::query()->where('current_balance', '>', 0)->sum('current_balance')))
                ->color('danger')->descriptionIcon('heroicon-o-truck');
        }

        $low = Product::query()->where('is_active', true)->where('current_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock')->count();
        $out = Product::query()->where('is_active', true)->where('current_stock', '<=', 0)->count();
        $stats[] = Stat::make('कुल सामान', (string) Product::query()->where('is_active', true)->count())
            ->description("कम stock: {$low} · सकिएको: {$out}")->color($out ? 'danger' : ($low ? 'warning' : 'success'))->descriptionIcon('heroicon-o-cube');
        $stats[] = Stat::make('ग्राहक / Supplier', Customer::query()->where('is_active', true)->count() . ' / ' . Supplier::query()->where('is_active', true)->count())
            ->color('gray')->descriptionIcon('heroicon-o-users');

        return $stats;
    }

    private function last7Days(): array
    {
        $rows = Sale::query()->where('status', 'completed')->where('sale_date', '>=', today()->subDays(6))
            ->selectRaw('DATE(sale_date) d, SUM(grand_total) t')->groupByRaw('DATE(sale_date)')->pluck('t', 'd');
        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $out[] = (float) ($rows[today()->subDays($i)->toDateString()] ?? 0);
        }

        return $out;
    }
}
