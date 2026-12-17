<?php

namespace App\Filament\Pages;

use App\Filament\Support\UI;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\HeldBill;
use App\Models\ProductUnit;
use App\Models\Setting;
use App\Services\Inventory\UnitConverter;
use App\Services\Pricing\PriceResolver;
use App\Services\Product\ProductService;
use App\Services\Sales\SaleCalculator;
use App\Services\Sales\SaleService;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;

/**
 * POS — keyboard र barcode scanner बाट चल्ने बिक्री काउन्टर।
 * F2 खोज | F4 ग्राहक | F8 नगद | F9 बिक्री पूरा | Esc खोज खाली
 * हिसाब SaleCalculator बाट (SaleService ले पनि यही प्रयोग गर्छ)। अन्तिम जाँच Server मा हुन्छ।
 */
class Pos extends Page
{
    protected string $view = 'filament.pages.pos';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-shopping-cart';

    protected static string|\UnitEnum|null $navigationGroup = 'बिक्री';

    protected static ?string $navigationLabel = 'POS (बिक्री काउन्टर)';

    protected static ?string $title = 'POS — बिक्री काउन्टर';

    protected static ?int $navigationSort = 1;

    protected Width|string|null $maxContentWidth = Width::Full;

    public string $search = '';

    /** @var array<string, array> */
    public array $cart = [];

    public ?int $customerId = null;

    public string $customerSearch = '';

    public string $billTo = 'customer';

    public string $tier = 'auto';

    public $billDiscount = 0;

    /** भुक्तानी माध्यम: cash | bank | qr | split (मिश्रित) */
    public string $payMethod = 'cash';

    /** नगद/Bank/QR मध्ये एउटा मात्र हुँदा प्राप्त रकम */
    public $received = 0;

    public string $payRef = '';

    public $cash = 0;

    public $bank = 0;

    public $qr = 0;

    public string $bankRef = '';

    public string $qrRef = '';

    public string $walkinName = '';

    public string $notes = '';

    public string $overrideReason = '';

    public string $idempotencyKey = '';

    public ?int $heldBillId = null;

    public ?int $lastSaleId = null;

    public string $printFormat = 'thermal';

    public static function canAccess(): bool
    {
        return UI::can('pos.access') && UI::can('sale.create');
    }

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $this->printFormat = (string) Setting::get('default_print_format', 'thermal');
    }

    // ───────── खोज र Cart ─────────

    #[Computed]
    public function searchResults(): array
    {
        $s = trim($this->search);
        if (mb_strlen($s) < 2) {
            return [];
        }

        return ProductUnit::query()->with(['product.units.unit', 'unit'])
            ->whereHas('product', fn ($q) => $q->where('is_active', true)->where(fn ($q) => $q
                ->where('name', 'like', "%{$s}%")->orWhere('name_np', 'like', "%{$s}%")->orWhere('code', $s)))
            ->orWhere('barcode', $s)
            ->orderByDesc('is_default_sale')->limit(15)->get()
            ->map(fn (ProductUnit $pu) => [
                'id' => $pu->id,
                'name' => $pu->product->name . ($pu->product->name_np ? " / {$pu->product->name_np}" : ''),
                'unit' => $pu->unit->name_np ?: $pu->unit->name,
                'retail' => Money::format($pu->retail_price, false, false),
                'wholesale' => Money::cmp($pu->wholesale_price, 0) > 0 ? Money::format($pu->wholesale_price, false, false) : null,
                'stock' => $pu->product->stockBreakdown(),
                'out' => Money::cmp($pu->product->current_stock, 0) <= 0,
            ])->all();
    }

    /** Scanner ले Enter पठाउँछ */
    public function scan(): void
    {
        $code = trim($this->search);
        if ($code === '') {
            return;
        }
        $pu = app(ProductService::class)->findByScan($code);
        if (! $pu) {
            $results = $this->searchResults;
            if (count($results) === 1) {
                $this->addUnit($results[0]['id']);

                return;
            }
            if (count($results) === 0) {
                Notification::make()->title("'{$code}' भेटिएन")->warning()->send();
            }

            return;
        }
        $this->addUnit($pu->id);
    }

    public function addUnit(int $productUnitId): void
    {
        $pu = ProductUnit::query()->with(['product.units.unit', 'product.baseUnit', 'unit'])->find($productUnitId);
        if (! $pu || ! $pu->product->is_active) {
            return;
        }
        foreach ($this->cart as $key => $row) {
            if ($row['product_id'] === $pu->product_id && (int) $row['unit_id'] === $pu->unit_id) {
                $this->cart[$key]['qty'] = (float) $row['qty'] + 1;
                $this->reprice($key);
                $this->search = '';

                return;
            }
        }
        $key = 'r' . Str::random(8);
        $this->cart[$key] = [
            'product_id' => $pu->product_id,
            'unit_id' => $pu->unit_id,
            'name' => $pu->product->name_np ?: $pu->product->name,
            'code' => $pu->product->code,
            'units' => $pu->product->units->mapWithKeys(fn ($u) => [$u->unit_id => ($u->unit->name_np ?: $u->unit->name) . ($u->is_base ? '' : ' (' . rtrim(rtrim((string) $u->conversion_factor, '0'), '.') . ')')])->all(),
            'qty' => 1,
            'rate' => 0,
            'list_rate' => 0,
            'discount' => 0,
            'manual' => false,
            'note' => null,
            'vat_applicable' => (bool) $pu->product->vat_applicable,
            'stock' => $pu->product->stockBreakdown(),
        ];
        $this->reprice($key);
        $this->search = '';
    }

    public function updated(string $property): void
    {
        if (preg_match('/^cart\.(\w+)\.(unit_id|qty)$/', $property, $m)) {
            $this->reprice($m[1]);
        } elseif (preg_match('/^cart\.(\w+)\.rate$/', $property, $m)) {
            $this->cart[$m[1]]['manual'] = (float) $this->cart[$m[1]]['rate'] !== (float) $this->cart[$m[1]]['list_rate'];
        } elseif (in_array($property, ['customerId', 'tier', 'billTo'], true)) {
            foreach (array_keys($this->cart) as $k) {
                $this->cart[$k]['manual'] = false;
                $this->reprice($k);
            }
        }
    }

    public function inc(string $key): void
    {
        $this->cart[$key]['qty'] = (float) $this->cart[$key]['qty'] + 1;
        $this->reprice($key);
    }

    public function dec(string $key): void
    {
        $q = (float) $this->cart[$key]['qty'] - 1;
        if ($q <= 0) {
            $this->removeRow($key);

            return;
        }
        $this->cart[$key]['qty'] = $q;
        $this->reprice($key);
    }

    public function removeRow(string $key): void
    {
        unset($this->cart[$key]);
    }

    private function reprice(string $key): void
    {
        $row = $this->cart[$key] ?? null;
        if (! $row) {
            return;
        }
        $pu = ProductUnit::query()->where('product_id', $row['product_id'])->where('unit_id', $row['unit_id'])->first();
        if (! $pu) {
            return;
        }
        $p = app(PriceResolver::class)->rate($pu, $this->effectiveTier(), max(0.001, (float) $row['qty']));
        $this->cart[$key]['list_rate'] = $p['rate'];
        $this->cart[$key]['note'] = $p['note'];
        if (! $row['manual']) {
            $this->cart[$key]['rate'] = $p['rate'];
        }
    }

    // ───────── ग्राहक ─────────

    #[Computed]
    public function customer(): ?Customer
    {
        return $this->customerId ? Customer::query()->with(['group', 'school'])->find($this->customerId) : null;
    }

    #[Computed]
    public function customerResults(): array
    {
        $s = trim($this->customerSearch);
        if (mb_strlen($s) < 2) {
            return [];
        }

        return Customer::query()->with('group')->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('name_np', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('code', $s))
            ->limit(10)->get()
            ->map(fn (Customer $c) => ['id' => $c->id, 'label' => $c->displayName(), 'balance' => Money::format($c->current_balance)])->all();
    }

    public function selectCustomer(int $id): void
    {
        $this->customerId = $id;
        $this->customerSearch = '';
        $this->billTo = 'customer';
        $this->updated('customerId');
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->billTo = 'customer';
        $this->updated('customerId');
    }

    private function effectiveTier(): string
    {
        return app(PriceResolver::class)->tier($this->customer, $this->tier === 'auto' ? null : $this->tier);
    }

    // ───────── हिसाब ─────────

    #[Computed]
    public function totals(): array
    {
        if ($this->cart === []) {
            return ['ok' => true, 'grand_total' => '0.00', 'subtotal' => '0.00', 'item_discount' => '0.00', 'bill_discount' => '0.00', 'vat_amount' => '0.00', 'lines' => []];
        }
        try {
            $calc = app(SaleCalculator::class)->calculate(
                array_map(fn ($r) => ['qty' => $r['qty'] ?: 0, 'rate' => $r['rate'] ?: 0, 'discount' => $r['discount'] ?: 0, 'vat_applicable' => $r['vat_applicable']], $this->cart),
                $this->billDiscount ?: 0
            );

            return ['ok' => true] + $calc['totals'] + ['lines' => array_map(fn ($l) => $l['line_total'], $calc['lines'])];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'grand_total' => '0.00', 'lines' => []];
        }
    }

    #[Computed]
    public function payment(): array
    {
        $grand = $this->totals['grand_total'];
        $tendered = Money::add(...array_column($this->paymentLines(), 'amount'));
        $paid = Money::min($tendered, $grand);

        return [
            'tendered' => Money::round($tendered),
            'change' => Money::round(Money::max(0, Money::sub($tendered, $grand))),
            'due' => Money::round(Money::sub($grand, $paid)),
        ];
    }

    #[Computed]
    public function creditWarning(): ?string
    {
        $due = $this->payment['due'];
        if (Money::cmp($due, 0) <= 0) {
            return null;
        }
        $acc = $this->billTo === 'school' ? $this->customer?->school : $this->customer;
        if (! $acc) {
            return 'बाँकी रकम छ — उधारोका लागि ग्राहक छान्नुहोस्।';
        }
        if (! $acc->canBuyOnCredit()) {
            return "{$acc->name} लाई उधारो दिन मिल्दैन।";
        }
        $limit = $acc->effectiveCreditLimit();
        $after = Money::add($acc->current_balance, $due);
        if ($limit > 0 && Money::cmp($after, $limit) > 0) {
            return 'उधारो सीमा नाघ्छ (सीमा ' . Money::format($limit) . ', बिलपछि ' . Money::format($after) . ')' . (UI::can('customer.credit_override') ? ' — कारण लेखेर स्वीकृत गर्न सक्नुहुन्छ।' : '');
        }

        return null;
    }

    /** छानिएको माध्यमअनुसार भुक्तानीका line */
    private function paymentLines(): array
    {
        if ($this->payMethod === 'split') {
            return [
                ['method' => 'cash', 'amount' => $this->cash ?: 0],
                ['method' => 'bank', 'amount' => $this->bank ?: 0, 'reference' => $this->bankRef ?: null],
                ['method' => 'qr', 'amount' => $this->qr ?: 0, 'reference' => $this->qrRef ?: null],
            ];
        }

        return [['method' => $this->payMethod, 'amount' => $this->received ?: 0, 'reference' => $this->payRef ?: null]];
    }

    /** "ठ्याक्कै" — बाँकी पूरा रकम भर्ने */
    public function fillCash(): void
    {
        if ($this->payMethod === 'split') {
            $this->cash = (float) Money::round(Money::max(0, Money::sub($this->totals['grand_total'], Money::add($this->bank ?: 0, $this->qr ?: 0))));
        } else {
            $this->received = (float) Money::round($this->totals['grand_total']);
        }
    }

    /** छिटो रकम बटन (+१००, +५००, +१०००) */
    public function addCash(int $amount): void
    {
        if ($this->payMethod === 'split') {
            $this->cash = (float) Money::round(Money::add($this->cash ?: 0, max(0, $amount)));
        } else {
            $this->received = (float) Money::round(Money::add($this->received ?: 0, max(0, $amount)));
        }
    }

    public function updatedPayMethod(string $value): void
    {
        $this->payRef = '';
        // Bank / QR मा फिर्ता (change) हुँदैन — ठ्याक्कै रकम आफैं भर्ने
        if (in_array($value, ['bank', 'qr'], true)) {
            $this->received = (float) Money::round($this->totals['grand_total']);
        }
        if ($value === 'split') {
            $this->cash = (float) ($this->received ?: 0);
        }
    }

    // ───────── बिक्री पूरा ─────────

    public function checkout(): void
    {
        if ($this->cart === []) {
            Notification::make()->title('Cart खाली छ')->warning()->send();

            return;
        }
        $payload = [
            'idempotency_key' => $this->idempotencyKey,
            'customer_id' => $this->customerId,
            'bill_to' => $this->billTo,
            'customer_name' => $this->walkinName ?: null,
            'price_tier' => $this->tier === 'auto' ? null : $this->tier,
            'bill_discount' => $this->billDiscount ?: 0,
            'notes' => $this->notes ?: null,
            'held_bill_id' => $this->heldBillId,
            'credit_override_reason' => $this->overrideReason ?: null,
            'items' => array_values(array_map(fn ($r) => [
                'product_id' => $r['product_id'], 'unit_id' => (int) $r['unit_id'], 'qty' => $r['qty'],
                'rate' => $r['manual'] ? $r['rate'] : null, 'discount' => $r['discount'] ?: 0,
            ], $this->cart)),
            'payments' => array_values(array_filter($this->paymentLines(), fn ($p) => (float) $p['amount'] > 0)),
        ];

        $sale = UI::run(fn () => app(SaleService::class)->checkout($payload, auth()->user()));
        if (! $sale) {
            return;
        }
        Notification::make()->title("बिक्री सम्पन्न — {$sale->invoice_no}")
            ->body('जम्मा ' . Money::format($sale->grand_total) . (Money::cmp($sale->change_amount, 0) > 0 ? ' | फिर्ता ' . Money::format($sale->change_amount) : '') . (Money::cmp($sale->due_amount, 0) > 0 ? ' | उधारो ' . Money::format($sale->due_amount) : ''))
            ->success()->send();
        $this->lastSaleId = $sale->id;
        $url = route('print.sale', [$sale->id, $this->printFormat]);
        $this->js("window.open('{$url}', '_blank')");
        $this->resetBill();
    }

    public function resetBill(): void
    {
        $this->reset(['search', 'cart', 'customerId', 'customerSearch', 'billTo', 'tier', 'billDiscount', 'payMethod', 'received', 'payRef', 'cash', 'bank', 'qr', 'bankRef', 'qrRef', 'walkinName', 'notes', 'overrideReason', 'heldBillId']);
        $this->idempotencyKey = (string) Str::uuid();
    }

    // ───────── Hold / Resume ─────────

    #[Computed]
    public function heldBills(): array
    {
        return HeldBill::query()->where('user_id', auth()->id())->latest()->limit(10)->get()
            ->map(fn ($h) => ['id' => $h->id, 'label' => $h->label ?: ('Bill #' . $h->id), 'items' => count($h->cart['cart'] ?? []), 'time' => $h->created_at->format('H:i')])->all();
    }

    public function hold(): void
    {
        if ($this->cart === []) {
            return;
        }
        HeldBill::query()->updateOrCreate(['id' => $this->heldBillId], [
            'user_id' => auth()->id(),
            'label' => $this->customer?->name ?: ($this->walkinName ?: null),
            'cart' => ['cart' => $this->cart, 'customerId' => $this->customerId, 'billTo' => $this->billTo, 'tier' => $this->tier, 'billDiscount' => $this->billDiscount, 'walkinName' => $this->walkinName, 'notes' => $this->notes],
        ]);
        Notification::make()->title('बिल Hold गरियो')->success()->send();
        $this->resetBill();
    }

    public function resume(int $id): void
    {
        $h = HeldBill::query()->where('user_id', auth()->id())->find($id);
        if (! $h) {
            return;
        }
        $this->resetBill();
        $s = $h->cart;
        $this->cart = $s['cart'] ?? [];
        $this->customerId = $s['customerId'] ?? null;
        $this->billTo = $s['billTo'] ?? 'customer';
        $this->tier = $s['tier'] ?? 'auto';
        $this->billDiscount = $s['billDiscount'] ?? 0;
        $this->walkinName = $s['walkinName'] ?? '';
        $this->notes = $s['notes'] ?? '';
        $this->heldBillId = $h->id;
        // मूल्य र stock फेरि ताजा गर्ने
        foreach (array_keys($this->cart) as $k) {
            $this->cart[$k]['stock'] = \App\Models\Product::find($this->cart[$k]['product_id'])?->stockBreakdown();
            $this->reprice($k);
        }
    }

    public function deleteHeld(int $id): void
    {
        HeldBill::query()->where('user_id', auth()->id())->whereKey($id)->delete();
    }

    public function canWholesale(): bool
    {
        return UI::can('sale.use_wholesale');
    }

    public function canEditPrice(): bool
    {
        return UI::can('sale.edit_price');
    }
}
