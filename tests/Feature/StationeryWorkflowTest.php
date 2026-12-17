<?php

namespace Tests\Feature;

use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\TransactionLine;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\UnitConverter;
use App\Services\Payment\PaymentService;
use App\Services\Product\ProductService;
use App\Services\Purchase\PurchaseReturnService;
use App\Services\Purchase\PurchaseService;
use App\Services\Reports\ReportService;
use App\Services\Sales\SaleService;
use App\Services\Sales\SalesReturnService;
use App\Support\Money;
use App\Support\NepaliDate;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * पसलका मुख्य काम: Unit conversion, खरिद, POS बिक्री, उधारो, थोक/खुद्रा, फिर्ता, नाफा, हिसाब मिलान।
 * चलाउने: php artisan test --filter=StationeryWorkflowTest
 */
class StationeryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'password123', 'is_active' => true]);
        $this->admin->assignRole(User::SUPER_ADMIN);
        $this->cashier = User::query()->create(['name' => 'Cashier', 'email' => 'cashier@test.local', 'password' => 'password123', 'is_active' => true]);
        $this->cashier->assignRole('Sales Staff');
        $this->actingAs($this->admin);
    }

    /** Pencil: base Piece, Dozen = 12, Box = 120 */
    private function pencil(): Product
    {
        $u = Unit::query()->pluck('id', 'short_name');
        $p = Product::query()->create([
            'code' => app(ProductService::class)->nextCode(), 'name' => 'Doms Pencil', 'name_np' => 'डोम्स पेन्सिल',
            'category_id' => Category::query()->first()->id, 'base_unit_id' => $u['pcs'], 'min_stock' => 24,
        ]);
        $p->units()->createMany([
            ['unit_id' => $u['pcs'], 'conversion_factor' => 1, 'retail_price' => 10, 'wholesale_price' => 8, 'min_selling_price' => 7, 'is_base' => true, 'is_default_sale' => true],
            ['unit_id' => $u['doz'], 'conversion_factor' => 12, 'retail_price' => 110, 'wholesale_price' => 90, 'min_selling_price' => 80],
            ['unit_id' => $u['box'], 'conversion_factor' => 120, 'retail_price' => 1050, 'wholesale_price' => 850, 'min_selling_price' => 800, 'is_default_purchase' => true],
        ]);
        app(ProductService::class)->afterSave($p);

        return $p->fresh(['units.unit', 'baseUnit']);
    }

    private function supplier(): Supplier
    {
        return Supplier::query()->create(['code' => 'SUP-T1', 'name' => 'Kathmandu Suppliers']);
    }

    private function customer(string $group, array $extra = []): Customer
    {
        return Customer::query()->create($extra + [
            'code' => 'CUS-' . Str::random(5), 'name' => ucfirst($group) . ' ' . Str::random(3),
            'customer_group_id' => CustomerGroup::query()->where('code', $group)->value('id'),
        ]);
    }

    /** 2 Box @ 900, ढुवानी 120 → 240 पिस, landed cost = (1800 + 120) / 240 = 8.00 */
    private function buy(Product $p, int $boxes = 2, float $rate = 900, float $charges = 120, float $paid = 0): Purchase
    {
        $purchase = Purchase::query()->create([
            'supplier_id' => $this->supplier()->id, 'purchase_date' => today(), 'other_charges' => $charges,
            'paid_amount' => $paid, 'payment_method' => $paid > 0 ? 'cash' : null, 'status' => 'draft',
        ]);
        $purchase->items()->create(['product_id' => $p->id, 'unit_id' => Unit::query()->where('short_name', 'box')->value('id'), 'qty' => $boxes, 'rate' => $rate]);

        return app(PurchaseService::class)->confirm($purchase, $this->admin);
    }

    private function sell(Product $p, string $unit, $qty, array $extra = [], ?User $user = null): Sale
    {
        return app(SaleService::class)->checkout($extra + [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $p->id, 'unit_id' => Unit::query()->where('short_name', $unit)->value('id'), 'qty' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ], $user ?? $this->admin);
    }

    private function assertBooksBalanced(): void
    {
        $this->assertSame(
            Money::round(TransactionLine::query()->sum('debit')),
            Money::round(TransactionLine::query()->sum('credit')),
            'Trial balance मिलेन'
        );
    }

    public function test_unit_conversion_and_breakdown(): void
    {
        $p = $this->pencil();
        $conv = app(UnitConverter::class);
        $this->assertSame('240.000', $conv->toBase($p, Unit::query()->where('short_name', 'box')->value('id'), 2));
        $this->assertSame('6.000', $conv->toBase($p, Unit::query()->where('short_name', 'doz')->value('id'), 0.5));
        $this->assertStringContainsString('२ बक्स', NepaliNumberHelper::np($conv->breakdown($p, 253)));

        $this->expectException(BusinessException::class);
        $conv->toBase($p, Unit::query()->where('short_name', 'doz')->value('id'), 0.1); // 1.2 पिस — अमान्य
    }

    public function test_purchase_confirm_adds_stock_with_landed_cost(): void
    {
        $p = $this->pencil();
        $purchase = $this->buy($p);

        $p->refresh();
        $this->assertSame('confirmed', $purchase->status);
        $this->assertEquals(240, (float) $p->current_stock);
        $this->assertEquals(8.0, (float) $p->avg_cost);
        $this->assertEquals(1920, (float) Supplier::query()->first()->current_balance);
        $this->assertBooksBalanced();
    }

    public function test_pos_sale_reduces_stock_and_blocks_overselling(): void
    {
        $p = $this->pencil();
        $this->buy($p);

        $sale = $this->sell($p, 'doz', 2, ['payments' => [['method' => 'cash', 'amount' => 500]]]);
        $this->assertEquals(220, (float) $sale->grand_total);
        $this->assertEquals(280, (float) $sale->change_amount);
        $this->assertEquals(216, (float) $p->fresh()->current_stock);
        $this->assertEquals(192, (float) $sale->total_cost); // 24 × 8

        try {
            $this->sell($p, 'box', 2);
            $this->fail('Stock भन्दा बढी बिक्री हुनु हुँदैनथ्यो');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('stock पुगेन', $e->getMessage());
        }
        $this->assertEquals(216, (float) $p->fresh()->current_stock, 'असफल बिक्रीले stock घटाउनु हुँदैन');
        $this->assertBooksBalanced();
    }

    public function test_same_idempotency_key_creates_one_sale(): void
    {
        $p = $this->pencil();
        $this->buy($p);
        $key = (string) Str::uuid();
        $data = ['idempotency_key' => $key, 'items' => [['product_id' => $p->id, 'unit_id' => $p->base_unit_id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10]]];
        $a = app(SaleService::class)->checkout($data, $this->admin);
        $b = app(SaleService::class)->checkout($data, $this->admin);
        $this->assertSame($a->id, $b->id);
        $this->assertEquals(239, (float) $p->fresh()->current_stock);
    }

    public function test_school_gets_wholesale_and_cashier_cannot_force_wholesale(): void
    {
        $p = $this->pencil();
        $this->buy($p);
        $school = $this->customer(CustomerGroup::SCHOOL, ['name' => 'Shree School']);

        $sale = $this->sell($p, 'doz', 1, ['customer_id' => $school->id]);
        $this->assertSame('wholesale', $sale->price_tier);
        $this->assertEquals(90, (float) $sale->grand_total);

        $this->expectException(BusinessException::class);
        $this->sell($p, 'doz', 1, ['price_tier' => 'wholesale'], $this->cashier);
    }

    public function test_credit_limit_and_student_school_accounts_are_separate(): void
    {
        $p = $this->pencil();
        $this->buy($p);
        $school = $this->customer(CustomerGroup::SCHOOL);
        $student = $this->customer(CustomerGroup::STUDENT, ['school_id' => $school->id, 'credit_limit' => 100]);

        // विद्यार्थीको खातामा ५० उधारो
        $s1 = $this->sell($p, 'pcs', 5, ['customer_id' => $student->id, 'payments' => []]);
        $this->assertEquals(50, (float) $student->fresh()->current_balance);
        $this->assertEquals(0, (float) $school->fresh()->current_balance);

        // सोही विद्यार्थीले लिएको सामान विद्यालयको खातामा (थोक मूल्य होइन — विद्यार्थीको tier)
        $s2 = $this->sell($p, 'pcs', 3, ['customer_id' => $student->id, 'bill_to' => 'school', 'payments' => []]);
        $this->assertSame($school->id, $s2->account_customer_id);
        $this->assertEquals(30, (float) $school->fresh()->current_balance);
        $this->assertEquals(50, (float) $student->fresh()->current_balance);

        // सीमा १०० — ६० थप्दा ११० हुन्छ → रोकिनुपर्छ
        try {
            $this->sell($p, 'pcs', 6, ['customer_id' => $student->id, 'payments' => []], $this->cashier);
            $this->fail('उधारो सीमा नाघ्नु हुँदैनथ्यो');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('सीमा', $e->getMessage());
        }

        // Walk-in लाई उधारो छैन
        $this->expectException(BusinessException::class);
        $this->sell($p, 'pcs', 1, ['payments' => []]);
    }

    public function test_collection_is_allocated_to_oldest_bill_first(): void
    {
        $p = $this->pencil();
        $this->buy($p);
        $c = $this->customer(CustomerGroup::REGULAR);
        $a = $this->sell($p, 'pcs', 10, ['customer_id' => $c->id, 'payments' => []]);
        $b = $this->sell($p, 'pcs', 5, ['customer_id' => $c->id, 'payments' => []]);

        app(PaymentService::class)->collect($c, 120, 'cash', today()->toDateString(), null, null, $this->admin);
        $this->assertEquals(0, (float) $a->fresh()->balance_due);
        $this->assertEquals(30, (float) $b->fresh()->balance_due);
        $this->assertEquals(30, (float) $c->fresh()->current_balance);
        $this->assertBooksBalanced();
    }

    public function test_sales_return_restocks_and_profit_is_correct(): void
    {
        $p = $this->pencil();
        $this->buy($p);                                  // लागत 8/पिस
        $sale = $this->sell($p, 'doz', 2);               // 220 बिक्री, लागत 192
        $item = $sale->items->first();

        $ret = app(SalesReturnService::class)->create($sale, [['sale_item_id' => $item->id, 'qty' => 1, 'restock' => true]], 'साइज मिलेन', 'refund', 'cash', $this->admin);
        $this->assertSame('approved', $ret->status);
        $this->assertEquals(110, (float) $ret->total);
        $this->assertEquals(228, (float) $p->fresh()->current_stock);

        $pl = app(ReportService::class)->run('profit_loss', ['from' => today()->toDateString(), 'to' => today()->toDateString()], $this->admin);
        $rows = collect($pl['rows'])->pluck('amount', 'item');
        $this->assertEquals(110, (float) $rows['= खुद बिक्री']);                   // 220 − 110
        $this->assertEquals(96, (float) $rows['(−) बेचिएको सामानको लागत (COGS)']); // 192 − 96
        $this->assertEquals(14, (float) $rows['= कुल नाफा (Gross Profit)']);

        // फेरि बढी फिर्ता गर्न नपाउने
        $this->expectException(BusinessException::class);
        app(SalesReturnService::class)->create($sale, [['sale_item_id' => $item->id, 'qty' => 2]], 'x', 'refund', 'cash', $this->admin);
    }

    public function test_cancel_sale_restores_stock_and_reverses_books(): void
    {
        $p = $this->pencil();
        $this->buy($p);
        $c = $this->customer(CustomerGroup::REGULAR);
        $sale = $this->sell($p, 'pcs', 20, ['customer_id' => $c->id, 'payments' => [['method' => 'cash', 'amount' => 50]]]);
        $this->assertEquals(150, (float) $c->fresh()->current_balance);

        app(SaleService::class)->cancel($sale, 'गल्ती बिल', $this->admin);
        $this->assertEquals(240, (float) $p->fresh()->current_stock);
        $this->assertEquals(0, (float) $c->fresh()->current_balance);
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertBooksBalanced();
    }

    public function test_purchase_cancel_blocked_when_stock_sold_and_purchase_return_works(): void
    {
        $p = $this->pencil();
        $purchase = $this->buy($p);
        $this->sell($p, 'box', 1);

        try {
            app(PurchaseService::class)->cancel($purchase, 'test', $this->admin);
            $this->fail('बिक्री भइसकेको stock को purchase cancel हुनु हुँदैन');
        } catch (BusinessException) {
            $this->assertEquals(120, (float) $p->fresh()->current_stock);
        }

        $item = $purchase->items()->first();
        $ret = app(PurchaseReturnService::class)->create($purchase, [['purchase_item_id' => $item->id, 'qty' => 1]], 'बिग्रिएको', 'adjust_due', null, $this->admin);
        $this->assertEquals(900, (float) $ret->total);
        $this->assertEquals(0, (float) $p->fresh()->current_stock);
        $this->assertEquals(1020, (float) Supplier::query()->first()->current_balance); // 1920 − 900
        $this->assertBooksBalanced();
    }

    public function test_vat_is_added_when_enabled(): void
    {
        Setting::set('vat_enabled', true);
        Setting::set('vat_rate', 13);
        $p = $this->pencil();
        $p->update(['vat_applicable' => true]);
        $this->buy($p);
        $sale = $this->sell($p, 'pcs', 10, ['bill_discount' => 10]);
        $this->assertEquals(90, (float) $sale->taxable_amount);
        $this->assertEquals(11.70, (float) $sale->vat_amount);
        $this->assertEquals(101.70, (float) $sale->grand_total);
        $this->assertBooksBalanced();
    }

    public function test_nepali_date_conversion(): void
    {
        $this->assertSame([2082, 1, 1], NepaliDate::toBs('2025-04-14'));
        $this->assertSame('2025-04-14', NepaliDate::toAd(2082, 1, 1)->toDateString());
        $this->assertSame('082/083', NepaliDate::fiscalYearName('2025-07-17'));
    }
}

/** test भित्र मात्र: breakdown को नेपाली अंक मिलाउन */
final class NepaliNumberHelper
{
    public static function np(string $s): string
    {
        return \App\Support\NepaliNumber::digits($s);
    }
}
