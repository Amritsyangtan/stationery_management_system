<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\HeldBill;
use App\Models\PaymentAllocation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockService;
use App\Services\Inventory\UnitConverter;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Party\PartyLedgerService;
use App\Services\Pricing\PriceResolver;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * POS checkout र बिक्री cancel।
 * सबै काम एउटै DB transaction मा — कुनै पनि चरण असफल भए stock/पैसा केही छुँदैन।
 */
class SaleService
{
    public function __construct(
        private StockService $stock,
        private UnitConverter $converter,
        private PriceResolver $prices,
        private SaleCalculator $calculator,
        private LedgerService $ledger,
        private PartyLedgerService $parties,
        private DocumentNumberService $numbers,
    ) {
    }

    /**
     * @param  array{
     *   idempotency_key?:string, customer_id?:?int, bill_to?:string, customer_name?:?string,
     *   price_tier?:?string, bill_discount?:mixed, notes?:?string, held_bill_id?:?int,
     *   credit_override_reason?:?string,
     *   items: array<int, array{product_id:int, unit_id:int, qty:mixed, rate?:mixed, discount?:mixed}>,
     *   payments?: array<int, array{method:string, amount:mixed, reference?:?string}>
     * }  $data
     */
    public function checkout(array $data, User $user): Sale
    {
        Authz::require($user, 'sale.create');

        $key = $data['idempotency_key'] ?? (string) Str::uuid();
        if ($existing = Sale::query()->where('idempotency_key', $key)->first()) {
            return $existing; // दोहोरो click — पहिलेकै bill फर्काउने
        }
        if (empty($data['items'])) {
            throw new BusinessException('Cart खाली छ।');
        }

        return DB::transaction(function () use ($data, $user, $key) {
            $now = now();

            // 1) ग्राहक र खाता (उधारो कसको नाममा)
            $customer = ! empty($data['customer_id']) ? Customer::query()->with('group')->lockForUpdate()->find($data['customer_id']) : null;
            if (! empty($data['customer_id']) && ! $customer) {
                throw new BusinessException('ग्राहक भेटिएन।');
            }
            $account = $customer;
            if (($data['bill_to'] ?? 'customer') === 'school') {
                if (! $customer?->school_id) {
                    throw new BusinessException('यो ग्राहक कुनै विद्यालयसँग जोडिएको छैन।');
                }
                $account = Customer::query()->with('group')->lockForUpdate()->find($customer->school_id);
            }

            // 2) Price tier
            $tier = $this->prices->tier($customer, $data['price_tier'] ?? null);
            if ($tier === 'wholesale' && ($customer?->effectivePriceTier() ?? 'retail') !== 'wholesale') {
                Authz::require($user, 'sale.use_wholesale', 'थोक मूल्यमा बेच्ने अनुमति छैन।');
            }

            // 3) Product lock र line तयार
            $products = $this->stock->lock(array_column($data['items'], 'product_id'));
            $lines = [];
            $demand = [];
            foreach ($data['items'] as $i => $item) {
                $p = $products[$item['product_id']] ?? null;
                if (! $p || ! $p->is_active) {
                    throw new BusinessException('सामान भेटिएन वा निष्क्रिय छ।');
                }
                $pu = $this->converter->productUnit($p, (int) $item['unit_id']);
                $baseQty = $this->converter->toBase($p, (int) $item['unit_id'], $item['qty']);
                $priced = $this->prices->rate($pu, $tier, $item['qty']);
                $rate = isset($item['rate']) && $item['rate'] !== '' ? Money::round($item['rate']) : $priced['rate'];

                if (Money::cmp($rate, $priced['rate']) !== 0) {
                    Authz::require($user, 'sale.edit_price', "'{$p->name}' को मूल्य बदल्ने अनुमति छैन।");
                }
                $discount = Money::round($item['discount'] ?? 0);
                $effective = Money::div(Money::sub(Money::mul($item['qty'], $rate), $discount), $item['qty']);
                if (Money::cmp($pu->min_selling_price, 0) > 0 && Money::cmp($effective, $pu->min_selling_price) < 0) {
                    Authz::require($user, 'sale.below_min_price', "'{$p->name}' न्यूनतम बिक्री मूल्य (रु. {$pu->min_selling_price}) भन्दा तल बेच्न मिल्दैन।");
                }

                $demand[$p->id] = Money::add($demand[$p->id] ?? '0', $baseQty);
                $lines[$i] = [
                    'product' => $p, 'unit_id' => (int) $item['unit_id'], 'qty' => Money::round($item['qty'], 3),
                    'factor' => $pu->conversion_factor, 'base_qty' => $baseQty, 'tier' => $priced['tier'],
                    'list_rate' => $priced['rate'], 'rate' => $rate, 'discount' => $discount,
                    'vat_applicable' => (bool) $p->vat_applicable,
                ];
            }

            // 4) Stock पुग्छ कि (lock भित्र फेरि जाँच)
            foreach ($demand as $pid => $need) {
                $p = $products[$pid];
                if (Money::cmp($p->current_stock, $need) < 0) {
                    throw new BusinessException(sprintf("'%s' को stock पुगेन। चाहिएको: %s, उपलब्ध: %s", $p->name, $this->converter->breakdown($p, $need), $this->converter->breakdown($p, $p->current_stock)));
                }
            }

            // 5) हिसाब
            $calc = $this->calculator->calculate($lines, $data['bill_discount'] ?? 0);
            $t = $calc['totals'];
            $grand = $t['grand_total'];

            // 6) भुक्तानी
            [$payments, $tendered, $cashTotal] = $this->normalizePayments($data['payments'] ?? []);
            $paid = Money::min($tendered, $grand);
            $change = Money::round(Money::sub($tendered, $paid));
            if (Money::cmp($change, $cashTotal) > 0) {
                throw new BusinessException('फिर्ता (change) नगदबाट मात्र दिन मिल्छ — Bank/QR मा बढी रकम लिन मिल्दैन।');
            }
            if (Money::cmp($change, 0) > 0) {
                foreach ($payments as &$pay) {
                    if ($pay['method'] === 'cash') {
                        $pay['amount'] = Money::round(Money::sub($pay['amount'], $change));
                        break;
                    }
                }
                unset($pay);
                $payments = array_values(array_filter($payments, fn ($p) => Money::cmp($p['amount'], 0) > 0));
            }
            $due = Money::round(Money::sub($grand, $paid));

            // 7) उधारो नियम
            $overrideReason = null;
            if (Money::cmp($due, 0) > 0) {
                Authz::require($user, 'sale.credit', 'उधारो बिक्री गर्ने अनुमति छैन।');
                if (! $account) {
                    throw new BusinessException("बाँकी रु. {$due} छ — उधारोका लागि दर्ता भएको ग्राहक छान्नुहोस् (Walk-in लाई उधारो दिइँदैन)।");
                }
                if (! $account->canBuyOnCredit()) {
                    throw new BusinessException("'{$account->name}' लाई उधारो दिन मिल्दैन (निष्क्रिय वा समूहमा उधारो बन्द)।");
                }
                $limit = $account->effectiveCreditLimit();
                $newBalance = Money::add($account->current_balance, $due);
                if ($limit > 0 && Money::cmp($newBalance, $limit) > 0) {
                    if (! Authz::can($user, 'customer.credit_override') || blank($data['credit_override_reason'] ?? null)) {
                        throw new BusinessException(sprintf('उधारो सीमा नाघ्यो। सीमा: %s, हालको बाँकी: %s, यो बिल पछि: %s', Money::format($limit), Money::format($account->current_balance), Money::format($newBalance)));
                    }
                    $overrideReason = $data['credit_override_reason'];
                }
            }

            // 8) Sale बनाउने
            $sale = Sale::query()->create([
                'invoice_no' => $this->numbers->next('sale', $now),
                'idempotency_key' => $key,
                'sale_date' => $now,
                'customer_id' => $customer?->id,
                'account_customer_id' => $account?->id,
                'customer_name' => $customer ? null : ($data['customer_name'] ?? null),
                'price_tier' => $tier,
                'status' => 'completed',
                'subtotal' => $t['subtotal'],
                'item_discount' => $t['item_discount'],
                'bill_discount' => $t['bill_discount'],
                'taxable_amount' => $t['taxable_amount'],
                'non_taxable_amount' => $t['non_taxable_amount'],
                'vat_amount' => $t['vat_amount'],
                'grand_total' => $grand,
                'tendered_amount' => Money::round($tendered),
                'paid_amount' => Money::round($paid),
                'due_amount' => $due,
                'balance_due' => $due,
                'change_amount' => $change,
                'notes' => $data['notes'] ?? null,
                'credit_override_reason' => $overrideReason,
                'created_by' => $user->id,
            ]);

            // 9) Items + stock घटाउने (cost = बिक्री अघिको WAC)
            $totalCost = '0';
            foreach ($calc['lines'] as $l) {
                $p = $l['product'];
                $unitCost = Money::s($p->avg_cost);
                $costTotal = Money::round(Money::mul($unitCost, $l['base_qty']));
                $totalCost = Money::add($totalCost, $costTotal);
                SaleItem::query()->create([
                    'sale_id' => $sale->id, 'product_id' => $p->id, 'unit_id' => $l['unit_id'],
                    'qty' => $l['qty'], 'conversion_factor' => $l['factor'], 'base_qty' => $l['base_qty'],
                    'price_tier' => $l['tier'], 'list_rate' => $l['list_rate'], 'rate' => $l['rate'],
                    'discount' => $l['discount'], 'bill_discount_share' => $l['bill_discount_share'],
                    'taxable_amount' => $l['taxable_amount'], 'vat_amount' => $l['vat_amount'],
                    'line_total' => $l['line_total'], 'unit_cost' => $unitCost, 'cost_total' => $costTotal,
                ]);
                $this->stock->out($p, $l['base_qty'], 'sale', $sale, $now, null, $sale->invoice_no);
            }
            $totalCost = Money::round($totalCost);
            $sale->update(['total_cost' => $totalCost]);

            // 10) Payment record
            foreach ($payments as $pay) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'method' => $pay['method'],
                    'account_id' => Account::forMethod($pay['method'])->id,
                    'amount' => $pay['amount'],
                    'reference' => $pay['reference'] ?? null,
                ]);
            }

            // 11) ग्राहक खाता
            if ($account) {
                $this->parties->customer($account, $now->toDateString(), 'sale', $grand, 0, $sale, "बिक्री {$sale->invoice_no}" . ($account->id !== $customer?->id ? " ({$customer?->name})" : ''));
                if (Money::cmp($paid, 0) > 0) {
                    $this->parties->customer($account, $now->toDateString(), 'payment', 0, $paid, $sale, "बिक्रीमा भुक्तानी {$sale->invoice_no}");
                }
            }

            // 12) Journal
            $jl = [];
            foreach ($payments as $pay) {
                $jl[] = ['account' => Account::forMethod($pay['method'])->code, 'debit' => $pay['amount']];
            }
            if (Money::cmp($due, 0) > 0) {
                $jl[] = ['account' => Account::RECEIVABLE, 'debit' => $due, 'party' => $account];
            }
            $jl[] = ['account' => Account::SALES, 'credit' => Money::sub($grand, $t['vat_amount'])];
            $jl[] = ['account' => Account::VAT_PAYABLE, 'credit' => $t['vat_amount']];
            $jl[] = ['account' => Account::COGS, 'debit' => $totalCost];
            $jl[] = ['account' => Account::INVENTORY, 'credit' => $totalCost];
            $this->ledger->post($now->toDateString(), $sale, "बिक्री {$sale->invoice_no}", $jl);

            if (! empty($data['held_bill_id'])) {
                HeldBill::query()->whereKey($data['held_bill_id'])->where('user_id', $user->id)->delete();
            }
            if ($overrideReason) {
                $sale->logAction('credit_override', $overrideReason, ['due' => $due, 'customer' => $account?->name]);
            }

            return $sale->fresh(['items', 'payments']);
        });
    }

    public function cancel(Sale $sale, string $reason, User $user): Sale
    {
        Authz::require($user, 'sale.cancel', 'बिक्री cancel गर्ने अनुमति छैन।');
        if (blank($reason)) {
            throw new BusinessException('Cancel गर्नुको कारण लेख्नुहोस्।');
        }

        return DB::transaction(function () use ($sale, $reason, $user) {
            $sale = Sale::query()->with('items')->lockForUpdate()->findOrFail($sale->id);
            if ($sale->status !== 'completed') {
                throw new BusinessException('यो बिल पहिले नै cancel भइसकेको छ।');
            }
            if ($sale->returns()->where('status', '!=', 'rejected')->exists()) {
                throw new BusinessException('यो बिलमा Return भइसकेको छ — Cancel होइन, Sales Return प्रयोग गर्नुहोस्।');
            }

            $today = now();
            $products = $this->stock->lock($sale->items->pluck('product_id')->all());
            foreach ($sale->items as $item) {
                $this->stock->in($products[$item->product_id], $item->base_qty, $item->unit_cost, 'sale_cancel', $sale, $today, "Cancel {$sale->invoice_no}");
            }

            if ($sale->account_customer_id) {
                $account = Customer::query()->lockForUpdate()->find($sale->account_customer_id);
                $this->parties->customer($account, $today->toDateString(), 'reversal', 0, $sale->grand_total, $sale, "बिक्री cancel {$sale->invoice_no}");
                if (Money::cmp($sale->paid_amount, 0) > 0) {
                    $this->parties->customer($account, $today->toDateString(), 'reversal', $sale->paid_amount, 0, $sale, "भुक्तानी फिर्ता {$sale->invoice_no}");
                }
                // पछि गरिएको असुली अब advance (allocation हटाइन्छ)
                PaymentAllocation::query()->where('invoice_type', $sale->getMorphClass())->where('invoice_id', $sale->id)->delete();
            }

            $this->ledger->reverseFor($sale, $today->toDateString(), "बिक्री cancel {$sale->invoice_no}");

            $sale->update([
                'status' => 'cancelled', 'balance_due' => 0, 'cancelled_at' => $today,
                'cancelled_by' => $user->id, 'cancel_reason' => $reason,
            ]);
            $sale->logAction('cancelled', $reason);

            return $sale;
        });
    }

    public function markPrinted(Sale $sale): void
    {
        Sale::query()->whereKey($sale->id)->increment('print_count');
    }

    /** @return array{0: array, 1: string, 2: string} [payments, tendered, cashTotal] */
    private function normalizePayments(array $payments): array
    {
        $out = [];
        $tendered = '0';
        $cash = '0';
        foreach ($payments as $p) {
            $amount = Money::round($p['amount'] ?? 0);
            if (Money::cmp($amount, 0) <= 0) {
                continue;
            }
            if (! in_array($p['method'] ?? '', ['cash', 'bank', 'qr'], true)) {
                throw new BusinessException('भुक्तानी माध्यम मिलेन।');
            }
            $out[] = ['method' => $p['method'], 'amount' => $amount, 'reference' => $p['reference'] ?? null];
            $tendered = Money::add($tendered, $amount);
            if ($p['method'] === 'cash') {
                $cash = Money::add($cash, $amount);
            }
        }

        return [$out, $tendered, $cash];
    }
}
