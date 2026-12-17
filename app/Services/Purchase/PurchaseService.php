<?php

namespace App\Services\Purchase;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockService;
use App\Services\Inventory\UnitConverter;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Party\PartyLedgerService;
use App\Services\Payment\PaymentService;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Purchase: Draft (stock नछुने) → Confirm (stock + खाता) → Cancel (उल्टो)।
 * Landed cost = (line net − bill discount share + other charge share) ÷ base qty
 */
class PurchaseService
{
    public function __construct(
        private StockService $stock,
        private UnitConverter $converter,
        private LedgerService $ledger,
        private PartyLedgerService $parties,
        private DocumentNumberService $numbers,
        private PaymentService $payments,
    ) {
    }

    /** Draft को हिसाब फेरि गर्ने (form save पछि) */
    public function recalculate(Purchase $purchase): Purchase
    {
        $purchase->loadMissing('items.product.units', 'items.product.baseUnit');
        $vatEnabled = (bool) Setting::get('vat_enabled', false);
        $vatRate = Money::s(Setting::get('vat_rate', 13));

        $sumNet = '0';
        $rows = [];
        foreach ($purchase->items as $item) {
            $pu = $this->converter->productUnit($item->product, $item->unit_id);
            $gross = Money::round(Money::mul($item->qty, $item->rate));
            $disc = Money::round($item->discount);
            if (Money::cmp($disc, $gross) > 0) {
                throw new BusinessException("'{$item->product->name}' को discount रकमभन्दा बढी भयो।");
            }
            $net = Money::round(Money::sub($gross, $disc));
            $rows[] = [$item, $pu, $net];
            $sumNet = Money::add($sumNet, $net);
        }

        $billDisc = Money::round($purchase->bill_discount);
        $charges = Money::round($purchase->other_charges);
        if (Money::cmp($billDisc, $sumNet) > 0) {
            throw new BusinessException('Bill discount कुल रकमभन्दा बढी भयो।');
        }

        $t = ['subtotal' => '0', 'item_discount' => '0', 'taxable' => '0', 'vat' => '0', 'lines' => '0'];
        $allocDisc = '0';
        $allocCharge = '0';
        $n = count($rows);
        foreach ($rows as $i => [$item, $pu, $net]) {
            $last = $i === $n - 1;
            $dShare = $last ? Money::round(Money::sub($billDisc, $allocDisc)) : Money::round(Money::div(Money::mul($billDisc, $net), $sumNet));
            $cShare = $last ? Money::round(Money::sub($charges, $allocCharge)) : Money::round(Money::div(Money::mul($charges, $net), $sumNet));
            $allocDisc = Money::add($allocDisc, $dShare);
            $allocCharge = Money::add($allocCharge, $cShare);

            $base = Money::round(Money::sub($net, $dShare));
            $vat = $vatEnabled && $item->product->vat_applicable ? Money::round(Money::div(Money::mul($base, $vatRate), 100)) : '0.00';
            $baseQty = $this->converter->toBase($item->product, $item->unit_id, $item->qty);
            $landed = Money::round(Money::div(Money::add($base, $cShare), $baseQty), 4);

            $item->update([
                'conversion_factor' => $pu->conversion_factor,
                'base_qty' => $baseQty,
                'bill_discount_share' => $dShare,
                'charge_share' => $cShare,
                'vat_amount' => $vat,
                'line_total' => Money::round(Money::add($base, $vat)),
                'landed_unit_cost' => $landed,
            ]);

            $t['subtotal'] = Money::add($t['subtotal'], Money::mul($item->qty, $item->rate));
            $t['item_discount'] = Money::add($t['item_discount'], $item->discount);
            $t['taxable'] = Money::add($t['taxable'], $base);
            $t['vat'] = Money::add($t['vat'], $vat);
            $t['lines'] = Money::add($t['lines'], $base, $vat);
        }

        $grand = Money::round(Money::add($t['lines'], $charges));
        $paid = Money::round($purchase->paid_amount);
        if (Money::cmp($paid, $grand) > 0) {
            throw new BusinessException('भुक्तानी रकम कुल रकमभन्दा बढी भयो।');
        }
        $purchase->update([
            'subtotal' => Money::round($t['subtotal']),
            'item_discount' => Money::round($t['item_discount']),
            'taxable_amount' => Money::round($t['taxable']),
            'vat_amount' => Money::round($t['vat']),
            'grand_total' => $grand,
            'due_amount' => Money::round(Money::sub($grand, $paid)),
        ]);

        return $purchase->refresh();
    }

    public function confirm(Purchase $purchase, User $user): Purchase
    {
        Authz::require($user, 'purchase.confirm', 'Purchase confirm गर्ने अनुमति छैन।');

        return DB::transaction(function () use ($purchase, $user) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status !== 'draft') {
                throw new BusinessException('Draft purchase मात्र confirm गर्न मिल्छ।');
            }
            if ($purchase->items()->count() === 0) {
                throw new BusinessException('Purchase मा कम्तीमा एउटा सामान हुनुपर्छ।');
            }
            if (Money::cmp($purchase->paid_amount, 0) > 0 && ! $purchase->payment_method) {
                throw new BusinessException('भुक्तानी माध्यम छान्नुहोस्।');
            }

            $purchase = $this->recalculate($purchase);
            $date = $purchase->purchase_date;
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($purchase->supplier_id);
            $purchase->update(['purchase_no' => $this->numbers->next('purchase', $date)]);

            $products = $this->stock->lock($purchase->items->pluck('product_id')->all());
            $inventory = '0';
            foreach ($purchase->items as $item) {
                $this->stock->in($products[$item->product_id], $item->base_qty, $item->landed_unit_cost, 'purchase', $purchase, $date, $purchase->purchase_no);
                $inventory = Money::add($inventory, Money::sub($item->line_total, $item->vat_amount), $item->charge_share);
                // पछिल्लो खरिद मूल्य product unit मा सम्झिने
                Product::query()->find($item->product_id)?->units()->where('unit_id', $item->unit_id)->update(['purchase_price' => $item->rate]);
            }

            $this->parties->supplier($supplier, $date, 'purchase', 0, $purchase->grand_total, $purchase, "खरिद {$purchase->purchase_no}" . ($purchase->supplier_invoice_no ? " (Bill {$purchase->supplier_invoice_no})" : ''));
            $this->ledger->post($date, $purchase, "खरिद {$purchase->purchase_no}", [
                ['account' => Account::INVENTORY, 'debit' => Money::round($inventory)],
                ['account' => Account::VAT_RECEIVABLE, 'debit' => $purchase->vat_amount],
                ['account' => Account::PAYABLE, 'credit' => $purchase->grand_total, 'party' => $supplier],
            ]);

            $purchase->update([
                'status' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by' => $user->id,
                'balance_due' => $purchase->grand_total,
            ]);

            if (Money::cmp($purchase->paid_amount, 0) > 0) {
                $this->payments->paySupplier($supplier, $purchase->paid_amount, $purchase->payment_method, $date, $purchase->payment_reference, "खरिद {$purchase->purchase_no} सँगै भुक्तानी", $user, $purchase);
            }

            return $purchase->fresh();
        });
    }

    public function cancel(Purchase $purchase, string $reason, User $user): Purchase
    {
        Authz::require($user, 'purchase.cancel', 'Purchase cancel गर्ने अनुमति छैन।');
        if (blank($reason)) {
            throw new BusinessException('Cancel को कारण लेख्नुहोस्।');
        }

        return DB::transaction(function () use ($purchase, $reason, $user) {
            $purchase = Purchase::query()->with('items')->lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status === 'draft') {
                $purchase->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);

                return $purchase;
            }
            if ($purchase->status !== 'confirmed') {
                throw new BusinessException('यो purchase पहिले नै cancel भइसकेको छ।');
            }
            if ($purchase->returns()->exists()) {
                throw new BusinessException('यो purchase मा return भइसकेको छ — cancel गर्न मिल्दैन।');
            }

            $date = now();
            $products = $this->stock->lock($purchase->items->pluck('product_id')->all());
            foreach ($purchase->items as $item) {
                // stock पहिले नै बिक्री भएर पुग्दैन भने StockService ले रोक्छ
                $this->stock->out($products[$item->product_id], $item->base_qty, 'purchase_cancel', $purchase, $date, (string) $item->landed_unit_cost, "Cancel {$purchase->purchase_no}");
            }

            $supplier = Supplier::query()->lockForUpdate()->findOrFail($purchase->supplier_id);
            $this->parties->supplier($supplier, $date->toDateString(), 'reversal', $purchase->grand_total, 0, $purchase, "खरिद cancel {$purchase->purchase_no}");
            $this->ledger->reverseFor($purchase, $date->toDateString(), "खरिद cancel {$purchase->purchase_no}");
            PaymentAllocation::query()->where('invoice_type', $purchase->getMorphClass())->where('invoice_id', $purchase->id)->delete();

            $purchase->update(['status' => 'cancelled', 'balance_due' => 0, 'cancelled_at' => $date, 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
            $purchase->logAction('cancelled', $reason);

            return $purchase;
        });
    }
}
