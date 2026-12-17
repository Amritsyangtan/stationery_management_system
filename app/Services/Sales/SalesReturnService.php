<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\PaymentAllocation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockService;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Party\PartyLedgerService;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Sales Return: Request (pending) → Approve (stock + पैसा) वा Reject।
 * Approve अनुमति भएकाले बनाए तुरुन्तै approve हुन्छ।
 * Settlement: refund (नगद/Bank फिर्ता) वा reduce_due (ग्राहकको खातामा जम्मा — exchange का लागि पनि)।
 */
class SalesReturnService
{
    public function __construct(
        private StockService $stock,
        private LedgerService $ledger,
        private PartyLedgerService $parties,
        private DocumentNumberService $numbers,
    ) {
    }

    /**
     * @param  array<int, array{sale_item_id:int, qty:mixed, restock?:bool}>  $items  qty = बिक्री भएकै unit मा
     */
    public function create(Sale $sale, array $items, string $reason, string $settlement, ?string $refundMethod, User $user): SalesReturn
    {
        Authz::require($user, 'sales_return.create');
        if (blank($reason)) {
            throw new BusinessException('Return को कारण लेख्नुहोस्।');
        }
        if (! in_array($settlement, ['refund', 'reduce_due'], true)) {
            throw new BusinessException('Settlement मिलेन।');
        }
        if ($settlement === 'refund' && ! in_array($refundMethod, ['cash', 'bank', 'qr'], true)) {
            throw new BusinessException('फिर्ता दिने माध्यम छान्नुहोस्।');
        }

        $return = DB::transaction(function () use ($sale, $items, $reason, $settlement, $refundMethod, $user) {
            $sale = Sale::query()->with('items')->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status !== 'completed') {
                throw new BusinessException('Cancel भएको बिलको return हुँदैन।');
            }
            if ($settlement === 'reduce_due' && ! $sale->account_customer_id) {
                throw new BusinessException('Walk-in बिलमा खातामा जम्मा गर्न मिल्दैन — Refund छान्नुहोस्।');
            }

            $rows = [];
            $amountExcl = '0';
            $vat = '0';
            foreach ($items as $row) {
                if (Money::cmp($row['qty'] ?? 0, 0) <= 0) {
                    continue;
                }
                /** @var SaleItem $si */
                $si = $sale->items->firstWhere('id', (int) $row['sale_item_id']);
                if (! $si) {
                    throw new BusinessException('यो सामान यो बिलमा छैन।');
                }
                $baseQty = Money::round(Money::mul($row['qty'], $si->conversion_factor), 3);
                $pending = SalesReturnItem::query()->where('sale_item_id', $si->id)
                    ->whereHas('salesReturn', fn ($q) => $q->where('status', 'pending'))->sum('base_qty');
                $available = Money::sub(Money::sub($si->base_qty, $si->returned_base_qty), $pending);
                if (Money::cmp($baseQty, $available) > 0) {
                    throw new BusinessException("'{$si->product?->name}' — फिर्ता मात्रा बिक्री भएको भन्दा बढी भयो।");
                }
                $ratio = Money::div($baseQty, $si->base_qty);
                $lineVat = Money::round(Money::mul($si->vat_amount, $ratio));
                $lineExcl = Money::round(Money::mul(Money::sub($si->line_total, $si->vat_amount), $ratio));
                $rows[] = [
                    'sale_item_id' => $si->id, 'product_id' => $si->product_id, 'unit_id' => $si->unit_id,
                    'qty' => Money::round($row['qty'], 3), 'base_qty' => $baseQty,
                    'amount_excl_vat' => $lineExcl, 'vat_amount' => $lineVat,
                    'unit_cost' => $si->unit_cost, 'restock' => (bool) ($row['restock'] ?? true),
                ];
                $amountExcl = Money::add($amountExcl, $lineExcl);
                $vat = Money::add($vat, $lineVat);
            }
            if ($rows === []) {
                throw new BusinessException('फिर्ता गर्ने सामान छान्नुहोस्।');
            }

            $ret = SalesReturn::query()->create([
                'return_no' => $this->numbers->next('sales_return'),
                'sale_id' => $sale->id,
                'return_date' => now()->toDateString(),
                'reason' => $reason,
                'amount_excl_vat' => Money::round($amountExcl),
                'vat_amount' => Money::round($vat),
                'total' => Money::round(Money::add($amountExcl, $vat)),
                'settlement' => $settlement,
                'refund_method' => $settlement === 'refund' ? $refundMethod : null,
                'status' => 'pending',
                'created_by' => $user->id,
            ]);
            foreach ($rows as $r) {
                $ret->items()->create($r);
            }

            return $ret;
        });

        if (Authz::can($user, 'sales_return.approve')) {
            return $this->approve($return, $user, true);
        }

        return $return;
    }

    public function approve(SalesReturn $ret, User $user, bool $selfCreated = false): SalesReturn
    {
        Authz::require($user, 'sales_return.approve');
        if (! $selfCreated) {
            Authz::requireDifferentApprover($user, $ret->created_by);
        }

        return DB::transaction(function () use ($ret, $user) {
            $ret = SalesReturn::query()->with(['items.saleItem', 'sale'])->lockForUpdate()->findOrFail($ret->id);
            if ($ret->status !== 'pending') {
                throw new BusinessException('यो return पहिले नै निर्णय भइसकेको छ।');
            }
            $sale = Sale::query()->lockForUpdate()->findOrFail($ret->sale_id);
            $date = now();

            $products = $this->stock->lock($ret->items->pluck('product_id')->all());
            $costRestocked = '0';
            foreach ($ret->items as $item) {
                $si = SaleItem::query()->lockForUpdate()->findOrFail($item->sale_item_id);
                if (Money::cmp(Money::add($si->returned_base_qty, $item->base_qty), $si->base_qty) > 0) {
                    throw new BusinessException('फिर्ता मात्रा बिक्री भएको भन्दा बढी भयो।');
                }
                $si->update(['returned_base_qty' => Money::round(Money::add($si->returned_base_qty, $item->base_qty), 3)]);
                if ($item->restock) {
                    $this->stock->in($products[$item->product_id], $item->base_qty, $item->unit_cost, 'sale_return', $ret, $date, $ret->return_no);
                    $costRestocked = Money::add($costRestocked, Money::mul($item->base_qty, $item->unit_cost));
                }
            }
            $costRestocked = Money::round($costRestocked);

            $account = $sale->account_customer_id ? Customer::query()->lockForUpdate()->find($sale->account_customer_id) : null;
            if ($account) {
                $this->parties->customer($account, $date->toDateString(), 'return', 0, $ret->total, $ret, "Sales Return {$ret->return_no} ({$sale->invoice_no})");
                if ($ret->settlement === 'refund') {
                    $this->parties->customer($account, $date->toDateString(), 'refund', $ret->total, 0, $ret, "रकम फिर्ता {$ret->return_no}");
                }
            }

            // खातामा जम्मा भए यही बिलको बाँकी पहिले घटाउने
            if ($ret->settlement === 'reduce_due' && Money::cmp($sale->balance_due, 0) > 0) {
                $apply = Money::min($ret->total, $sale->balance_due);
                $sale->update(['balance_due' => Money::round(Money::sub($sale->balance_due, $apply))]);
                PaymentAllocation::query()->create([
                    'payment_type' => $ret->getMorphClass(), 'payment_id' => $ret->id,
                    'invoice_type' => $sale->getMorphClass(), 'invoice_id' => $sale->id, 'amount' => Money::round($apply),
                ]);
            }

            $credit = $ret->settlement === 'refund'
                ? ['account' => Account::forMethod($ret->refund_method)->code, 'credit' => $ret->total]
                : ['account' => Account::RECEIVABLE, 'credit' => $ret->total, 'party' => $account];
            $this->ledger->post($date->toDateString(), $ret, "Sales Return {$ret->return_no}", [
                ['account' => Account::SALES_RETURN, 'debit' => $ret->amount_excl_vat],
                ['account' => Account::VAT_PAYABLE, 'debit' => $ret->vat_amount],
                $credit,
                ['account' => Account::INVENTORY, 'debit' => $costRestocked],
                ['account' => Account::COGS, 'credit' => $costRestocked],
            ]);

            $ret->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => $date, 'cost_restocked' => $costRestocked]);

            return $ret;
        });
    }

    public function reject(SalesReturn $ret, string $reason, User $user): SalesReturn
    {
        Authz::require($user, 'sales_return.approve');
        if ($ret->status !== 'pending') {
            throw new BusinessException('यो return पहिले नै निर्णय भइसकेको छ।');
        }
        $ret->update(['status' => 'rejected', 'approved_by' => $user->id, 'approved_at' => now()]);
        $ret->logAction('rejected', $reason);

        return $ret;
    }
}
