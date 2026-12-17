<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Notifier;
use Illuminate\Console\Command;

/** बिहान: कम stock, सकिएको stock, उधारो, supplier बाँकी, स्वीकृत गर्न बाँकी काम */
class ShopAlerts extends Command
{
    protected $signature = 'shop:alerts';

    protected $description = 'Stock र बाँकी रकमको alert पठाउने';

    public function handle(): int
    {
        $out = Product::query()->where('is_active', true)->where('current_stock', '<=', 0)->pluck('name');
        $low = Product::query()->where('is_active', true)->where('current_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock')->pluck('name');
        if ($out->isNotEmpty()) {
            Notifier::toPermission('notifications.receive', "Stock सकियो: {$out->count()} सामान", $out->take(15)->implode(', '), 'danger');
        }
        if ($low->isNotEmpty()) {
            Notifier::toPermission('notifications.receive', "कम Stock: {$low->count()} सामान", $low->take(15)->implode(', '));
        }

        $over = Customer::query()->with('group')->where('current_balance', '>', 0)->get()
            ->filter(fn (Customer $c) => $c->effectiveCreditLimit() > 0 && (float) $c->current_balance > $c->effectiveCreditLimit());
        if ($over->isNotEmpty()) {
            Notifier::toPermission('report.party', "उधारो सीमा नाघेका ग्राहक: {$over->count()}", $over->take(10)->map(fn ($c) => "{$c->name} (" . Money::format($c->current_balance) . ')')->implode(', '), 'danger');
        }
        $oldDue = Sale::query()->where('status', 'completed')->where('balance_due', '>', 0)->where('sale_date', '<', now()->subDays(60))->count();
        if ($oldDue) {
            Notifier::toPermission('report.party', "६० दिनभन्दा पुराना उधारो बिल: {$oldDue}", 'Ageing report हेर्नुहोस्।');
        }
        $supplierDue = Supplier::query()->where('current_balance', '>', 0)->sum('current_balance');
        if ((float) $supplierDue > 0) {
            Notifier::toPermission('report.party', 'Supplier लाई तिर्न बाँकी: ' . Money::format($supplierDue));
        }

        $pending = [
            'Stock adjustment' => StockAdjustment::query()->where('status', 'pending')->count(),
            'Sales return' => SalesReturn::query()->where('status', 'pending')->count(),
            'खर्च' => Expense::query()->where('status', 'pending')->count(),
        ];
        $pending = array_filter($pending);
        if ($pending) {
            Notifier::toPermission('expense.approve', 'स्वीकृत गर्न बाँकी', collect($pending)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', '));
        }

        $this->info('Alert पठाइयो।');

        return self::SUCCESS;
    }
}
