<?php

namespace App\Services\Inventory;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Accounting\LedgerService;
use App\Services\Party\PartyLedgerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Opening stock र opening बाँकी — एक पटक मात्र post हुन्छ (opening_posted flag)।
 */
class OpeningBalanceService
{
    public function __construct(private StockService $stock, private LedgerService $ledger, private PartyLedgerService $parties)
    {
    }

    public function postProduct(Product $product): void
    {
        DB::transaction(function () use ($product) {
            $p = $this->stock->lock([$product->id])->first();
            if ($p->opening_posted || Money::cmp($p->opening_stock, 0) <= 0) {
                Product::query()->whereKey($p->id)->update(['opening_posted' => true]);

                return;
            }
            $cost = Money::cmp($p->opening_cost, 0) > 0 ? Money::s($p->opening_cost) : Money::s($p->baseProductUnit?->purchase_price ?? 0);
            $date = now()->toDateString();
            $this->stock->in($p, $p->opening_stock, $cost, 'opening', $p, $date, 'Opening stock');
            $value = Money::round(Money::mul($p->opening_stock, $cost));
            $this->ledger->post($date, $p, "Opening stock — {$p->name}", [
                ['account' => Account::INVENTORY, 'debit' => $value],
                ['account' => Account::OPENING_EQUITY, 'credit' => $value],
            ]);
            Product::query()->whereKey($p->id)->update(['opening_posted' => true, 'opening_cost' => $cost]);
        });
    }

    public function postCustomer(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $c = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            if ($c->opening_posted || Money::isZero($c->opening_balance)) {
                Customer::query()->whereKey($c->id)->update(['opening_posted' => true]);

                return;
            }
            $amt = Money::round($c->opening_balance);
            $date = now()->toDateString();
            $neg = Money::cmp($amt, 0) < 0;
            $abs = $neg ? Money::sub(0, $amt) : $amt;
            $this->parties->customer($c, $date, 'opening', $neg ? 0 : $abs, $neg ? $abs : 0, null, 'सुरुको बाँकी (Opening)');
            $this->ledger->post($date, $c, "Opening बाँकी — {$c->name}", [
                ['account' => Account::RECEIVABLE, 'debit' => $amt, 'party' => $c],
                ['account' => Account::OPENING_EQUITY, 'credit' => $amt],
            ]);
            Customer::query()->whereKey($c->id)->update(['opening_posted' => true]);
        });
    }

    public function postSupplier(Supplier $supplier): void
    {
        DB::transaction(function () use ($supplier) {
            $s = Supplier::query()->lockForUpdate()->findOrFail($supplier->id);
            if ($s->opening_posted || Money::isZero($s->opening_balance)) {
                Supplier::query()->whereKey($s->id)->update(['opening_posted' => true]);

                return;
            }
            $amt = Money::round($s->opening_balance);
            $date = now()->toDateString();
            $neg = Money::cmp($amt, 0) < 0;
            $abs = $neg ? Money::sub(0, $amt) : $amt;
            $this->parties->supplier($s, $date, 'opening', $neg ? $abs : 0, $neg ? 0 : $abs, null, 'सुरुको बाँकी (Opening)');
            $this->ledger->post($date, $s, "Opening बाँकी — {$s->name}", [
                ['account' => Account::OPENING_EQUITY, 'debit' => $amt],
                ['account' => Account::PAYABLE, 'credit' => $amt, 'party' => $s],
            ]);
            Supplier::query()->whereKey($s->id)->update(['opening_posted' => true]);
        });
    }
}
