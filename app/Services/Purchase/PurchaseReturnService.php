<?php

namespace App\Services\Purchase;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\PaymentAllocation;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockService;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Party\PartyLedgerService;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PurchaseReturnService
{
    public function __construct(
        private StockService $stock,
        private LedgerService $ledger,
        private PartyLedgerService $parties,
        private DocumentNumberService $numbers,
    ) {
    }

    /**
     * @param  array<int, array{purchase_item_id:int, qty:mixed}>  $items  qty = खरिद भएकै unit मा
     */
    public function create(Purchase $purchase, array $items, string $reason, string $settlement, ?string $refundMethod, User $user): PurchaseReturn
    {
        Authz::require($user, 'purchase_return.create');
        if (blank($reason)) {
            throw new BusinessException('Return को कारण लेख्नुहोस्।');
        }
        if (! in_array($settlement, ['adjust_due', 'refund'], true)) {
            throw new BusinessException('Settlement मिलेन।');
        }
        if ($settlement === 'refund' && ! in_array($refundMethod, ['cash', 'bank', 'qr', 'cheque'], true)) {
            throw new BusinessException('रकम फिर्ता आउने माध्यम छान्नुहोस्।');
        }

        return DB::transaction(function () use ($purchase, $items, $reason, $settlement, $refundMethod, $user) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status !== 'confirmed') {
                throw new BusinessException('Confirm भएको purchase मात्र return गर्न मिल्छ।');
            }
            $date = now();
            $ret = PurchaseReturn::query()->create([
                'return_no' => $this->numbers->next('purchase_return', $date),
                'purchase_id' => $purchase->id,
                'supplier_id' => $purchase->supplier_id,
                'return_date' => $date->toDateString(),
                'reason' => $reason,
                'settlement' => $settlement,
                'refund_method' => $settlement === 'refund' ? $refundMethod : null,
                'created_by' => $user->id,
            ]);

            $pis = PurchaseItem::query()->where('purchase_id', $purchase->id)->lockForUpdate()->get()->keyBy('id');
            $products = $this->stock->lock($pis->pluck('product_id')->all());
            $excl = '0';
            $vat = '0';
            $cost = '0';
            $any = false;
            foreach ($items as $row) {
                if (Money::cmp($row['qty'] ?? 0, 0) <= 0) {
                    continue;
                }
                $pi = $pis[(int) $row['purchase_item_id']] ?? throw new BusinessException('यो सामान यो purchase मा छैन।');
                $baseQty = Money::round(Money::mul($row['qty'], $pi->conversion_factor), 3);
                if (Money::cmp($baseQty, Money::sub($pi->base_qty, $pi->returned_base_qty)) > 0) {
                    throw new BusinessException("'{$products[$pi->product_id]->name}' — फिर्ता मात्रा खरिद भएको भन्दा बढी।");
                }
                $ratio = Money::div($baseQty, $pi->base_qty);
                $lineVat = Money::round(Money::mul($pi->vat_amount, $ratio));
                $lineExcl = Money::round(Money::mul(Money::sub($pi->line_total, $pi->vat_amount), $ratio));
                $lineCost = Money::round(Money::mul($baseQty, $pi->landed_unit_cost));

                $this->stock->out($products[$pi->product_id], $baseQty, 'purchase_return', $ret, $date, (string) $pi->landed_unit_cost, $ret->return_no);
                $pi->update(['returned_base_qty' => Money::round(Money::add($pi->returned_base_qty, $baseQty), 3)]);
                $ret->items()->create([
                    'purchase_item_id' => $pi->id, 'product_id' => $pi->product_id, 'unit_id' => $pi->unit_id,
                    'qty' => Money::round($row['qty'], 3), 'base_qty' => $baseQty,
                    'amount_excl_vat' => $lineExcl, 'vat_amount' => $lineVat, 'unit_cost' => $pi->landed_unit_cost,
                ]);
                $excl = Money::add($excl, $lineExcl);
                $vat = Money::add($vat, $lineVat);
                $cost = Money::add($cost, $lineCost);
                $any = true;
            }
            if (! $any) {
                throw new BusinessException('फिर्ता गर्ने सामान छान्नुहोस्।');
            }

            $total = Money::round(Money::add($excl, $vat));
            $cost = Money::round($cost);
            $ret->update(['amount_excl_vat' => Money::round($excl), 'vat_amount' => Money::round($vat), 'total' => $total, 'cost_total' => $cost]);

            $supplier = Supplier::query()->lockForUpdate()->findOrFail($purchase->supplier_id);
            $this->parties->supplier($supplier, $date->toDateString(), 'return', $total, 0, $ret, "Purchase Return {$ret->return_no} ({$purchase->purchase_no})");
            if ($settlement === 'refund') {
                $this->parties->supplier($supplier, $date->toDateString(), 'refund', 0, $total, $ret, "Supplier बाट रकम फिर्ता {$ret->return_no}");
            } elseif (Money::cmp($purchase->balance_due, 0) > 0) {
                $apply = Money::min($total, $purchase->balance_due);
                $purchase->update(['balance_due' => Money::round(Money::sub($purchase->balance_due, $apply))]);
                PaymentAllocation::query()->create([
                    'payment_type' => $ret->getMorphClass(), 'payment_id' => $ret->id,
                    'invoice_type' => $purchase->getMorphClass(), 'invoice_id' => $purchase->id, 'amount' => Money::round($apply),
                ]);
            }

            // landed cost मा ढुवानी आदि भएकाले फरक आउन सक्छ → Inventory gain/loss
            $diff = Money::round(Money::sub(Money::sub($total, $vat), $cost));
            $debit = $settlement === 'refund'
                ? ['account' => Account::forMethod($refundMethod)->code, 'debit' => $total]
                : ['account' => Account::PAYABLE, 'debit' => $total, 'party' => $supplier];
            $this->ledger->post($date->toDateString(), $ret, "Purchase Return {$ret->return_no}", [
                $debit,
                ['account' => Account::INVENTORY, 'credit' => $cost],
                ['account' => Account::VAT_RECEIVABLE, 'credit' => Money::round($vat)],
                Money::cmp($diff, 0) >= 0
                    ? ['account' => Account::INVENTORY_GAIN, 'credit' => $diff]
                    : ['account' => Account::INVENTORY_LOSS, 'debit' => Money::sub(0, $diff)],
            ]);

            return $ret->fresh('items');
        });
    }
}
