<?php

namespace App\Services\Party;

use App\Models\Customer;
use App\Models\CustomerLedgerEntry;
use App\Models\Supplier;
use App\Models\SupplierLedgerEntry;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * ग्राहक र Supplier को खाता (append-only)।
 * Customer: debit = ग्राहकले तिर्नुपर्ने बढ्छ, credit = घट्छ।
 * Supplier: credit = हामीले तिर्नुपर्ने बढ्छ, debit = घट्छ।
 * Caller ले party row पहिले lockForUpdate गरेको हुनुपर्छ।
 */
class PartyLedgerService
{
    public function customer(Customer $c, $date, string $type, $debit, $credit, ?Model $ref, string $narration): CustomerLedgerEntry
    {
        $balance = Money::round(Money::add($c->current_balance, Money::sub($debit, $credit)));
        $entry = CustomerLedgerEntry::query()->create([
            'customer_id' => $c->id,
            'entry_date' => $date,
            'type' => $type,
            'debit' => Money::round($debit),
            'credit' => Money::round($credit),
            'balance_after' => $balance,
            'reference_type' => $ref?->getMorphClass(),
            'reference_id' => $ref?->getKey(),
            'narration' => mb_substr($narration, 0, 250),
            'created_by' => auth()->id(),
        ]);
        Customer::query()->whereKey($c->id)->update(['current_balance' => $balance]);
        $c->current_balance = $balance;

        return $entry;
    }

    public function supplier(Supplier $s, $date, string $type, $debit, $credit, ?Model $ref, string $narration): SupplierLedgerEntry
    {
        $balance = Money::round(Money::add($s->current_balance, Money::sub($credit, $debit)));
        $entry = SupplierLedgerEntry::query()->create([
            'supplier_id' => $s->id,
            'entry_date' => $date,
            'type' => $type,
            'debit' => Money::round($debit),
            'credit' => Money::round($credit),
            'balance_after' => $balance,
            'reference_type' => $ref?->getMorphClass(),
            'reference_id' => $ref?->getKey(),
            'narration' => mb_substr($narration, 0, 250),
            'created_by' => auth()->id(),
        ]);
        Supplier::query()->whereKey($s->id)->update(['current_balance' => $balance]);
        $s->current_balance = $balance;

        return $entry;
    }

    /** Cache balance र ledger जोड मिलेको छ कि (reconcile command ले प्रयोग गर्छ) */
    public function customerMismatches(): array
    {
        $out = [];
        foreach (Customer::withTrashed()->get() as $c) {
            $sum = CustomerLedgerEntry::query()->where('customer_id', $c->id)->selectRaw('COALESCE(SUM(debit)-SUM(credit),0) b')->value('b');
            if (Money::cmp(Money::round($sum), Money::round($c->current_balance)) !== 0) {
                $out[] = "{$c->name}: cache {$c->current_balance}, ledger {$sum}";
            }
        }

        return $out;
    }
}
