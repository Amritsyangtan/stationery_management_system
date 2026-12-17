<?php

namespace App\Console\Commands;

use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\Sale;
use App\Support\Money;
use App\Support\NepaliDate;
use App\Support\Notifier;
use Illuminate\Console\Command;

class ShopDailySummary extends Command
{
    protected $signature = 'shop:daily-summary';

    protected $description = 'आजको बिक्री सारांश notification';

    public function handle(): int
    {
        $q = Sale::query()->where('status', 'completed')->whereDate('sale_date', today());
        $body = sprintf(
            "बिल: %d | बिक्री: %s | नगद/Bank: %s | उधारो: %s | असुली: %s | खर्च: %s",
            (clone $q)->count(),
            Money::format((clone $q)->sum('grand_total')),
            Money::format((clone $q)->sum('paid_amount')),
            Money::format((clone $q)->sum('due_amount')),
            Money::format(CustomerPayment::query()->whereNull('reversed_at')->whereDate('payment_date', today())->sum('amount')),
            Money::format(Expense::query()->where('status', 'approved')->whereDate('expense_date', today())->sum('amount')),
        );
        Notifier::toPermission('dashboard.financial', 'दैनिक सारांश — ' . NepaliDate::format(today()), $body, 'success');
        $this->info($body);

        return self::SUCCESS;
    }
}
