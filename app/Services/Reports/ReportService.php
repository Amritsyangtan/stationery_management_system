<?php

namespace App\Services\Reports;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\UnitConverter;
use App\Support\Authz;
use App\Support\Money;
use App\Support\NepaliDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * सबै Report यहीँबाट। हरेक report ले यस्तो array फर्काउँछ:
 * ['title'=>, 'columns'=>[key=>label], 'rows'=>[[key=>value]], 'totals'=>[key=>value]|null, 'note'=>?]
 * Rows मा कच्चा अंक (string) राखिन्छ; देखाउने बेला format हुन्छ।
 */
class ReportService
{
    /** key => [नाम, permission, चाहिने filter] */
    public const REPORTS = [
        'daily_sales' => ['दैनिक बिक्री', 'report.sales', []],
        'monthly_sales' => ['मासिक बिक्री (BS महिना)', 'report.sales', []],
        'yearly_sales' => ['वार्षिक बिक्री (आर्थिक वर्ष)', 'report.sales', []],
        'product_sales' => ['सामानअनुसार बिक्री', 'report.sales', []],
        'category_sales' => ['Categoryअनुसार बिक्री', 'report.sales', []],
        'top_products' => ['सबैभन्दा बढी बिक्री भएका सामान', 'report.sales', []],
        'user_sales' => ['प्रयोगकर्ताअनुसार बिक्री', 'report.sales', []],
        'retail_wholesale' => ['खुद्रा / थोक बिक्री', 'report.sales', []],
        'sales_return' => ['Sales Return', 'report.sales', []],
        'purchase' => ['खरिद', 'report.purchase', []],
        'purchase_return' => ['Purchase Return', 'report.purchase', []],
        'stock' => ['Stock', 'report.stock', []],
        'low_stock' => ['कम Stock', 'report.stock', []],
        'out_of_stock' => ['Stock सकिएका', 'report.stock', []],
        'stock_valuation' => ['Stock मूल्याङ्कन', 'report.financial', []],
        'stock_movement' => ['सामानको Stock Ledger', 'report.stock', ['product_id']],
        'customer_due' => ['ग्राहक बाँकी', 'report.party', []],
        'group_due' => ['समूहअनुसार उधारो (विद्यार्थी/शिक्षक/विद्यालय)', 'report.party', []],
        'school_student_due' => ['विद्यालयअनुसार विद्यार्थी बाँकी', 'report.party', ['school_id']],
        'ageing' => ['उधारो Ageing (कति दिन पुरानो)', 'report.party', []],
        'supplier_due' => ['Supplier बाँकी', 'report.party', []],
        'customer_ledger' => ['ग्राहक खाता (Ledger)', 'report.party', ['customer_id']],
        'supplier_ledger' => ['Supplier खाता (Ledger)', 'report.party', ['supplier_id']],
        'payment_collection' => ['असुली (Payment Collection)', 'report.party', []],
        'expense' => ['खर्च', 'report.financial', []],
        'profit_loss' => ['नाफा / नोक्सान', 'report.financial', []],
        'cash_book' => ['Cash Book', 'report.financial', []],
        'bank_book' => ['Bank Book (Bank + QR)', 'report.financial', []],
        'daily_summary' => ['दैनिक आय-व्यय सारांश', 'report.financial', []],
        'vat' => ['VAT Report', 'report.financial', []],
    ];

    public function __construct(private UnitConverter $converter)
    {
    }

    public static function available(?User $user): array
    {
        $out = [];
        foreach (self::REPORTS as $key => [$label, $perm]) {
            if (Authz::can($user, $perm) || ($perm === 'report.sales' && Authz::can($user, 'report.own_sales') && in_array($key, ['daily_sales', 'product_sales'], true))) {
                $out[$key] = $label;
            }
        }

        return $out;
    }

    public function run(string $key, array $f, ?User $user): array
    {
        if (! array_key_exists($key, self::available($user))) {
            throw new BusinessException('यो report हेर्ने अनुमति छैन।');
        }
        [$label, $perm, $required] = self::REPORTS[$key];
        foreach ($required as $r) {
            if (empty($f[$r])) {
                throw new BusinessException('यो report का लागि filter छान्नुहोस्: ' . $r);
            }
        }
        // Sales staff: आफ्नो बिक्री मात्र
        if ($perm === 'report.sales' && ! Authz::can($user, 'report.sales')) {
            $f['user_id'] = $user?->id;
        }
        $f['from'] = Carbon::parse($f['from'] ?? now()->startOfMonth())->startOfDay();
        $f['to'] = Carbon::parse($f['to'] ?? now())->endOfDay();

        $data = $this->{'r_' . $key}($f);
        $data['title'] = $label;
        $data['period'] = NepaliDate::format($f['from']) . ' देखि ' . NepaliDate::format($f['to']) . ' सम्म';

        return $data + ['totals' => null, 'note' => null];
    }

    // ───────────────────────── बिक्री ─────────────────────────

    private function salesBase(array $f)
    {
        return DB::table('sales')->where('sales.status', 'completed')
            ->whereBetween('sales.sale_date', [$f['from'], $f['to']])
            ->when($f['user_id'] ?? null, fn ($q, $u) => $q->where('sales.created_by', $u))
            ->when($f['customer_id'] ?? null, fn ($q, $c) => $q->where('sales.account_customer_id', $c));
    }

    private function salesColumns(string $first): array
    {
        return [$first => 'अवधि', 'bills' => 'बिल संख्या', 'subtotal' => 'कुल', 'discount' => 'छुट', 'vat' => 'VAT', 'grand' => 'जम्मा', 'paid' => 'नगद/Bank प्राप्त', 'due' => 'उधारो', 'cost' => 'लागत', 'profit' => 'नाफा'];
    }

    private function dailyRows(array $f): array
    {
        return $this->salesBase($f)
            ->selectRaw('DATE(sale_date) d, COUNT(*) bills, SUM(subtotal) subtotal, SUM(item_discount + bill_discount) discount, SUM(vat_amount) vat, SUM(grand_total) grand, SUM(paid_amount) paid, SUM(due_amount) due, SUM(total_cost) cost')
            ->groupByRaw('DATE(sale_date)')->orderBy('d')->get()
            ->map(fn ($r) => (array) $r + ['profit' => Money::round(Money::sub(Money::sub($r->grand, $r->vat), $r->cost))])->all();
    }

    private function groupSales(array $rows, callable $keyFn): array
    {
        $out = [];
        foreach ($rows as $r) {
            $k = $keyFn($r['d']);
            $out[$k] ??= ['period' => $k, 'bills' => 0, 'subtotal' => '0', 'discount' => '0', 'vat' => '0', 'grand' => '0', 'paid' => '0', 'due' => '0', 'cost' => '0', 'profit' => '0'];
            foreach (['bills', 'subtotal', 'discount', 'vat', 'grand', 'paid', 'due', 'cost', 'profit'] as $c) {
                $out[$k][$c] = Money::add($out[$k][$c], $r[$c]);
            }
        }

        return array_values($out);
    }

    private function withTotals(array $rows, array $cols, array $sumKeys): array
    {
        $tot = [];
        foreach ($sumKeys as $k) {
            $tot[$k] = Money::round(array_reduce($rows, fn ($c, $r) => Money::add($c, $r[$k] ?? 0), '0'));
        }

        return ['columns' => $cols, 'rows' => $rows, 'totals' => $tot];
    }

    private function r_daily_sales(array $f): array
    {
        $rows = array_map(fn ($r) => ['period' => NepaliDate::format($r['d'])] + $r, $this->dailyRows($f));
        $rows = array_map(fn ($r) => array_diff_key($r, ['d' => 1]), $rows);

        return $this->withTotals($rows, $this->salesColumns('period'), ['bills', 'subtotal', 'discount', 'vat', 'grand', 'paid', 'due', 'cost', 'profit']);
    }

    private function r_monthly_sales(array $f): array
    {
        $rows = $this->groupSales($this->dailyRows($f), function ($d) {
            [$y, $m] = NepaliDate::toBs($d);

            return NepaliDate::monthLabel($y, $m);
        });

        return $this->withTotals($rows, $this->salesColumns('period'), ['bills', 'subtotal', 'discount', 'vat', 'grand', 'paid', 'due', 'cost', 'profit']);
    }

    private function r_yearly_sales(array $f): array
    {
        $rows = $this->groupSales($this->dailyRows($f), fn ($d) => 'आ.व. ' . NepaliDate::fiscalYearName($d));

        return $this->withTotals($rows, $this->salesColumns('period'), ['bills', 'subtotal', 'discount', 'vat', 'grand', 'paid', 'due', 'cost', 'profit']);
    }

    private function itemSales(array $f, string $groupBy)
    {
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sale_date', [$f['from'], $f['to']])
            ->when($f['user_id'] ?? null, fn ($q, $u) => $q->where('sales.created_by', $u))
            ->when($f['category_id'] ?? null, fn ($q, $c) => $q->where('products.category_id', $c))
            ->groupBy($groupBy);
    }

    private function returnsBy(array $f, string $col): array
    {
        return DB::table('sales_return_items')
            ->join('sales_returns', 'sales_returns.id', '=', 'sales_return_items.sales_return_id')
            ->join('products', 'products.id', '=', 'sales_return_items.product_id')
            ->where('sales_returns.status', 'approved')
            ->whereBetween('sales_returns.return_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->groupBy($col)
            ->selectRaw("{$col} k, SUM(sales_return_items.base_qty) qty, SUM(sales_return_items.amount_excl_vat) amount, SUM(CASE WHEN sales_return_items.restock THEN sales_return_items.base_qty * sales_return_items.unit_cost ELSE 0 END) cost")
            ->get()->keyBy('k')->all();
    }

    private function r_product_sales(array $f): array
    {
        $rows = $this->itemSales($f, 'sale_items.product_id')
            ->selectRaw('sale_items.product_id pid, MAX(products.name) name, MAX(categories.name) category, SUM(sale_items.base_qty) qty, SUM(sale_items.line_total - sale_items.vat_amount) amount, SUM(sale_items.cost_total) cost')
            ->orderByDesc('amount')->get();
        $ret = $this->returnsBy($f, 'sales_return_items.product_id');
        $products = Product::withTrashed()->with('units.unit', 'baseUnit')->whereIn('id', $rows->pluck('pid'))->get()->keyBy('id');

        $out = [];
        foreach ($rows as $r) {
            $rq = $ret[$r->pid]->qty ?? 0;
            $netQty = Money::sub($r->qty, $rq);
            $amount = Money::round(Money::sub($r->amount, $ret[$r->pid]->amount ?? 0));
            $cost = Money::round(Money::sub($r->cost, $ret[$r->pid]->cost ?? 0));
            $out[] = [
                'name' => $r->name, 'category' => $r->category,
                'qty' => $products[$r->pid] ? $this->converter->breakdown($products[$r->pid], $netQty) : $netQty,
                'returned' => Money::round($rq, 3), 'amount' => $amount, 'cost' => $cost,
                'profit' => Money::round(Money::sub($amount, $cost)),
            ];
        }

        return $this->withTotals($out, ['name' => 'सामान', 'category' => 'Category', 'qty' => 'खुद मात्रा', 'returned' => 'फिर्ता (base)', 'amount' => 'खुद बिक्री (VAT बाहेक)', 'cost' => 'लागत', 'profit' => 'नाफा'], ['amount', 'cost', 'profit']);
    }

    private function r_category_sales(array $f): array
    {
        $rows = $this->itemSales($f, 'products.category_id')
            ->selectRaw('products.category_id cid, MAX(categories.name) category, COUNT(DISTINCT sales.id) bills, SUM(sale_items.line_total - sale_items.vat_amount) amount, SUM(sale_items.cost_total) cost')
            ->orderByDesc('amount')->get();
        $ret = $this->returnsBy($f, 'products.category_id');
        $out = $rows->map(function ($r) use ($ret) {
            $amount = Money::round(Money::sub($r->amount, $ret[$r->cid]->amount ?? 0));
            $cost = Money::round(Money::sub($r->cost, $ret[$r->cid]->cost ?? 0));

            return ['category' => $r->category, 'bills' => $r->bills, 'amount' => $amount, 'cost' => $cost, 'profit' => Money::round(Money::sub($amount, $cost))];
        })->all();

        return $this->withTotals($out, ['category' => 'Category', 'bills' => 'बिल', 'amount' => 'खुद बिक्री', 'cost' => 'लागत', 'profit' => 'नाफा'], ['amount', 'cost', 'profit']);
    }

    private function r_top_products(array $f): array
    {
        $rows = $this->itemSales($f, 'sale_items.product_id')
            ->selectRaw('sale_items.product_id pid, MAX(products.name) name, SUM(sale_items.base_qty) qty, SUM(sale_items.line_total) amount, COUNT(DISTINCT sales.id) bills')
            ->orderByDesc('amount')->limit((int) ($f['limit'] ?? 20))->get();
        $products = Product::withTrashed()->with('units.unit')->whereIn('id', $rows->pluck('pid'))->get()->keyBy('id');
        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = ['rank' => $i + 1, 'name' => $r->name, 'qty' => $this->converter->breakdown($products[$r->pid], $r->qty), 'bills' => $r->bills, 'amount' => Money::round($r->amount)];
        }

        return $this->withTotals($out, ['rank' => '#', 'name' => 'सामान', 'qty' => 'मात्रा', 'bills' => 'बिल', 'amount' => 'बिक्री रकम'], ['amount']);
    }

    private function r_user_sales(array $f): array
    {
        $rows = $this->salesBase($f)->leftJoin('users', 'users.id', '=', 'sales.created_by')
            ->selectRaw('MAX(users.name) user, COUNT(*) bills, SUM(grand_total) grand, SUM(paid_amount) paid, SUM(due_amount) due, SUM(item_discount + bill_discount) discount')
            ->groupBy('sales.created_by')->orderByDesc('grand')->get()->map(fn ($r) => (array) $r)->all();

        return $this->withTotals($rows, ['user' => 'प्रयोगकर्ता', 'bills' => 'बिल', 'discount' => 'छुट', 'grand' => 'जम्मा', 'paid' => 'प्राप्त', 'due' => 'उधारो'], ['bills', 'discount', 'grand', 'paid', 'due']);
    }

    private function r_retail_wholesale(array $f): array
    {
        $rows = $this->itemSales($f, 'sale_items.price_tier')
            ->selectRaw("sale_items.price_tier tier, COUNT(DISTINCT sales.id) bills, SUM(sale_items.line_total - sale_items.vat_amount) amount, SUM(sale_items.cost_total) cost")
            ->get()->map(fn ($r) => [
                'tier' => $r->tier === 'wholesale' ? 'थोक (Wholesale)' : 'खुद्रा (Retail)', 'bills' => $r->bills,
                'amount' => Money::round($r->amount), 'cost' => Money::round($r->cost), 'profit' => Money::round(Money::sub($r->amount, $r->cost)),
            ])->all();

        return $this->withTotals($rows, ['tier' => 'मूल्य प्रकार', 'bills' => 'बिल', 'amount' => 'बिक्री (VAT बाहेक)', 'cost' => 'लागत', 'profit' => 'नाफा'], ['amount', 'cost', 'profit']);
    }

    private function r_sales_return(array $f): array
    {
        $rows = DB::table('sales_returns')->join('sales', 'sales.id', '=', 'sales_returns.sale_id')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->whereBetween('sales_returns.return_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->orderBy('sales_returns.return_date')
            ->get(['sales_returns.*', 'sales.invoice_no', 'customers.name as customer'])
            ->map(fn ($r) => [
                'date' => NepaliDate::format($r->return_date), 'return_no' => $r->return_no, 'invoice' => $r->invoice_no,
                'customer' => $r->customer ?? 'Walk-in', 'reason' => $r->reason,
                'settlement' => $r->settlement === 'refund' ? 'फिर्ता (' . $r->refund_method . ')' : 'खातामा जम्मा',
                'status' => $r->status, 'total' => $r->status === 'approved' ? $r->total : '0',
            ])->all();

        return $this->withTotals($rows, ['date' => 'मिति', 'return_no' => 'Return नं', 'invoice' => 'Invoice', 'customer' => 'ग्राहक', 'reason' => 'कारण', 'settlement' => 'Settlement', 'status' => 'Status', 'total' => 'रकम'], ['total']);
    }

    // ───────────────────────── खरिद ─────────────────────────

    private function r_purchase(array $f): array
    {
        $rows = DB::table('purchases')->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('purchases.status', 'confirmed')
            ->whereBetween('purchases.purchase_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->when($f['supplier_id'] ?? null, fn ($q, $s) => $q->where('purchases.supplier_id', $s))
            ->orderBy('purchases.purchase_date')
            ->get(['purchases.*', 'suppliers.name as supplier'])
            ->map(fn ($r) => [
                'date' => NepaliDate::format($r->purchase_date), 'purchase_no' => $r->purchase_no, 'bill' => $r->supplier_invoice_no,
                'supplier' => $r->supplier, 'discount' => Money::add($r->item_discount, $r->bill_discount), 'vat' => $r->vat_amount,
                'charges' => $r->other_charges, 'grand' => $r->grand_total, 'balance' => $r->balance_due,
            ])->all();

        return $this->withTotals($rows, ['date' => 'मिति', 'purchase_no' => 'Purchase नं', 'bill' => 'Supplier Bill', 'supplier' => 'Supplier', 'discount' => 'छुट', 'vat' => 'VAT', 'charges' => 'अन्य खर्च', 'grand' => 'जम्मा', 'balance' => 'बाँकी'], ['discount', 'vat', 'charges', 'grand', 'balance']);
    }

    private function r_purchase_return(array $f): array
    {
        $rows = DB::table('purchase_returns')->join('suppliers', 'suppliers.id', '=', 'purchase_returns.supplier_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_returns.purchase_id')
            ->whereBetween('purchase_returns.return_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->get(['purchase_returns.*', 'suppliers.name as supplier', 'purchases.purchase_no'])
            ->map(fn ($r) => [
                'date' => NepaliDate::format($r->return_date), 'return_no' => $r->return_no, 'purchase' => $r->purchase_no,
                'supplier' => $r->supplier, 'reason' => $r->reason,
                'settlement' => $r->settlement === 'refund' ? 'रकम फिर्ता' : 'बाँकीमा मिलान', 'total' => $r->total,
            ])->all();

        return $this->withTotals($rows, ['date' => 'मिति', 'return_no' => 'Return नं', 'purchase' => 'Purchase', 'supplier' => 'Supplier', 'reason' => 'कारण', 'settlement' => 'Settlement', 'total' => 'रकम'], ['total']);
    }

    // ───────────────────────── Stock ─────────────────────────

    private function stockRows(callable $filter): array
    {
        $q = Product::query()->with(['units.unit', 'category', 'baseUnit'])->where('is_active', true)->orderBy('name');
        $filter($q);

        return $q->get()->map(fn (Product $p) => [
            'code' => $p->code, 'name' => $p->name, 'category' => $p->category?->name,
            'stock' => $this->converter->breakdown($p, $p->current_stock),
            'base_qty' => Money::round($p->current_stock, 3) . ' ' . ($p->baseUnit?->short_name ?? ''),
            'min' => Money::round($p->min_stock, 3), 'avg_cost' => Money::round($p->avg_cost, 2),
            'value' => Money::round(Money::mul($p->current_stock, $p->avg_cost)),
            'status' => Money::cmp($p->current_stock, 0) <= 0 ? 'सकियो' : ($p->isLowStock() ? 'कम' : 'ठीक'),
        ])->all();
    }

    private function r_stock(array $f): array
    {
        $rows = $this->stockRows(fn ($q) => $q->when($f['category_id'] ?? null, fn ($q, $c) => $q->where('category_id', $c)));
        $cols = ['code' => 'Code', 'name' => 'सामान', 'category' => 'Category', 'stock' => 'Stock', 'base_qty' => 'Base मात्रा', 'min' => 'न्यूनतम', 'status' => 'अवस्था'];

        return ['columns' => $cols, 'rows' => $rows];
    }

    private function r_low_stock(array $f): array
    {
        $rows = $this->stockRows(fn ($q) => $q->where('current_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock'));

        return ['columns' => ['code' => 'Code', 'name' => 'सामान', 'category' => 'Category', 'stock' => 'Stock', 'min' => 'न्यूनतम'], 'rows' => $rows];
    }

    private function r_out_of_stock(array $f): array
    {
        $rows = $this->stockRows(fn ($q) => $q->where('current_stock', '<=', 0));

        return ['columns' => ['code' => 'Code', 'name' => 'सामान', 'category' => 'Category', 'min' => 'न्यूनतम'], 'rows' => $rows];
    }

    private function r_stock_valuation(array $f): array
    {
        $rows = $this->stockRows(fn ($q) => $q->where('current_stock', '>', 0)->when($f['category_id'] ?? null, fn ($q, $c) => $q->where('category_id', $c)));
        $out = $this->withTotals($rows, ['code' => 'Code', 'name' => 'सामान', 'category' => 'Category', 'stock' => 'Stock', 'avg_cost' => 'औसत लागत (base)', 'value' => 'मूल्य'], ['value']);
        $out['note'] = 'मूल्य = Stock × Moving Weighted Average लागत। Ledger को Inventory: ' . Money::format(app(\App\Services\Accounting\LedgerService::class)->balance(Account::INVENTORY));

        return $out;
    }

    private function r_stock_movement(array $f): array
    {
        $p = Product::withTrashed()->with('units.unit')->findOrFail($f['product_id']);
        $opening = DB::table('stock_movements')->where('product_id', $p->id)->where('movement_date', '<', $f['from'])->selectRaw('COALESCE(SUM(qty_in) - SUM(qty_out),0) b')->value('b');
        $labels = ['opening' => 'Opening', 'purchase' => 'खरिद', 'purchase_cancel' => 'खरिद cancel', 'purchase_return' => 'खरिद फिर्ता', 'sale' => 'बिक्री', 'sale_cancel' => 'बिक्री cancel', 'sale_return' => 'बिक्री फिर्ता', 'adjust_in' => 'Adjustment (+)', 'adjust_out' => 'Adjustment (−)', 'damage' => 'बिग्रिएको', 'lost' => 'हराएको'];
        $rows = [['date' => '', 'type' => 'सुरुको मौज्दात', 'in' => '', 'out' => '', 'balance' => Money::round($opening, 3), 'cost' => '', 'note' => '']];
        foreach (DB::table('stock_movements')->where('product_id', $p->id)->whereBetween('movement_date', [$f['from'], $f['to']])->orderBy('id')->get() as $m) {
            $rows[] = ['date' => NepaliDate::format($m->movement_date), 'type' => $labels[$m->type] ?? $m->type, 'in' => (float) $m->qty_in ? $m->qty_in : '', 'out' => (float) $m->qty_out ? $m->qty_out : '', 'balance' => $m->balance_after, 'cost' => Money::round($m->unit_cost, 2), 'note' => $m->note];
        }

        return ['columns' => ['date' => 'मिति', 'type' => 'प्रकार', 'in' => 'आएको', 'out' => 'गएको', 'balance' => 'मौज्दात', 'cost' => 'लागत/unit', 'note' => 'विवरण'], 'rows' => $rows, 'note' => "{$p->name} — मात्रा base unit मा। हालको stock: " . $this->converter->breakdown($p, $p->current_stock)];
    }

    // ───────────────────────── उधारो / Party ─────────────────────────

    private function r_customer_due(array $f): array
    {
        $rows = Customer::query()->with(['group', 'school'])->where('current_balance', '!=', 0)
            ->when($f['group_id'] ?? null, fn ($q, $g) => $q->where('customer_group_id', $g))
            ->orderByDesc('current_balance')->get()
            ->map(fn (Customer $c) => [
                'name' => $c->name, 'group' => $c->group?->name_np, 'school' => $c->school?->name, 'phone' => $c->phone,
                'limit' => $c->effectiveCreditLimit() > 0 ? Money::round($c->effectiveCreditLimit()) : 'असीमित',
                'balance' => $c->current_balance,
            ])->all();

        return $this->withTotals($rows, ['name' => 'ग्राहक', 'group' => 'समूह', 'school' => 'विद्यालय', 'phone' => 'फोन', 'limit' => 'उधारो सीमा', 'balance' => 'बाँकी'], ['balance']);
    }

    private function r_group_due(array $f): array
    {
        $rows = CustomerGroup::query()->orderBy('id')->get()->map(function (CustomerGroup $g) {
            $q = Customer::query()->where('customer_group_id', $g->id);

            return [
                'group' => $g->name_np ?: $g->name,
                'customers' => (clone $q)->where('current_balance', '>', 0)->count(),
                'due' => Money::round((clone $q)->where('current_balance', '>', 0)->sum('current_balance')),
                'advance' => Money::round((clone $q)->where('current_balance', '<', 0)->sum('current_balance')),
            ];
        })->all();

        return $this->withTotals($rows, ['group' => 'समूह', 'customers' => 'बाँकी भएका ग्राहक', 'due' => 'कुल बाँकी', 'advance' => 'अग्रिम (advance)'], ['customers', 'due', 'advance']);
    }

    private function r_school_student_due(array $f): array
    {
        $school = Customer::query()->findOrFail($f['school_id']);
        $rows = Customer::query()->where('school_id', $school->id)->orderBy('class')->orderBy('name')->get()
            ->map(fn (Customer $c) => ['name' => $c->name, 'class' => $c->class, 'roll' => $c->roll_no, 'guardian' => trim($c->guardian_name . ' ' . $c->guardian_phone), 'balance' => $c->current_balance])->all();
        $out = $this->withTotals($rows, ['name' => 'विद्यार्थी', 'class' => 'कक्षा', 'roll' => 'रोल', 'guardian' => 'अभिभावक', 'balance' => 'बाँकी'], ['balance']);
        $out['note'] = "{$school->name} — विद्यालयको आफ्नै खाताको बाँकी (छुट्टै): " . Money::format($school->current_balance);

        return $out;
    }

    private function r_ageing(array $f): array
    {
        $asOf = $f['to'];
        $sales = DB::table('sales')->join('customers', 'customers.id', '=', 'sales.account_customer_id')
            ->leftJoin('customer_groups', 'customer_groups.id', '=', 'customers.customer_group_id')
            ->where('sales.status', 'completed')->where('sales.balance_due', '>', 0)
            ->when($f['group_id'] ?? null, fn ($q, $g) => $q->where('customers.customer_group_id', $g))
            ->get(['sales.account_customer_id as cid', 'customers.name', 'customer_groups.name_np as grp', 'sales.sale_date', 'sales.balance_due']);
        $rows = [];
        foreach ($sales as $s) {
            $days = (int) Carbon::parse($s->sale_date)->diffInDays($asOf);
            $bucket = $days <= 30 ? 'b30' : ($days <= 60 ? 'b60' : ($days <= 90 ? 'b90' : 'b90p'));
            $rows[$s->cid] ??= ['name' => $s->name, 'group' => $s->grp, 'b30' => '0', 'b60' => '0', 'b90' => '0', 'b90p' => '0', 'total' => '0'];
            $rows[$s->cid][$bucket] = Money::add($rows[$s->cid][$bucket], $s->balance_due);
            $rows[$s->cid]['total'] = Money::add($rows[$s->cid]['total'], $s->balance_due);
        }
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => Money::cmp($b['total'], $a['total']));
        $out = $this->withTotals($rows, ['name' => 'ग्राहक', 'group' => 'समूह', 'b30' => '०–३० दिन', 'b60' => '३१–६०', 'b90' => '६१–९०', 'b90p' => '९०+ दिन', 'total' => 'जम्मा'], ['b30', 'b60', 'b90', 'b90p', 'total']);
        $out['note'] = 'बिल अनुसार बाँकी (असुली पुराना बिलमा पहिले लागेको)। Opening बाँकी यसमा पर्दैन — ग्राहक बाँकी report हेर्नुहोस्।';

        return $out;
    }

    private function r_supplier_due(array $f): array
    {
        $rows = Supplier::query()->where('current_balance', '!=', 0)->orderByDesc('current_balance')->get()
            ->map(fn (Supplier $s) => ['name' => $s->name, 'phone' => $s->phone, 'pan' => $s->pan_vat, 'balance' => $s->current_balance])->all();

        return $this->withTotals($rows, ['name' => 'Supplier', 'phone' => 'फोन', 'pan' => 'PAN/VAT', 'balance' => 'तिर्न बाँकी'], ['balance']);
    }

    public function ledgerRows(string $table, string $fk, int $id, array $f, bool $isCustomer): array
    {
        $opening = DB::table($table)->where($fk, $id)->where('entry_date', '<', $f['from']->toDateString())
            ->selectRaw($isCustomer ? 'COALESCE(SUM(debit) - SUM(credit),0) b' : 'COALESCE(SUM(credit) - SUM(debit),0) b')->value('b');
        $rows = [['date' => '', 'type' => '', 'narration' => 'सुरुको बाँकी', 'debit' => '', 'credit' => '', 'balance' => Money::round($opening)]];
        $bal = Money::s($opening);
        foreach (DB::table($table)->where($fk, $id)->whereBetween('entry_date', [$f['from']->toDateString(), $f['to']->toDateString()])->orderBy('id')->get() as $e) {
            $bal = $isCustomer ? Money::add($bal, Money::sub($e->debit, $e->credit)) : Money::add($bal, Money::sub($e->credit, $e->debit));
            $rows[] = ['date' => NepaliDate::format($e->entry_date), 'type' => $e->type, 'narration' => $e->narration, 'debit' => $e->debit, 'credit' => $e->credit, 'balance' => Money::round($bal)];
        }

        return $rows;
    }

    private function r_customer_ledger(array $f): array
    {
        $c = Customer::withTrashed()->with('group')->findOrFail($f['customer_id']);
        $rows = $this->ledgerRows('customer_ledger_entries', 'customer_id', $c->id, $f, true);

        return ['columns' => ['date' => 'मिति', 'type' => 'प्रकार', 'narration' => 'विवरण', 'debit' => 'नामे (बिक्री)', 'credit' => 'जम्मा (भुक्तानी)', 'balance' => 'बाँकी'], 'rows' => $rows, 'note' => "{$c->name} ({$c->group?->name_np}) — हालको बाँकी: " . Money::format($c->current_balance)];
    }

    private function r_supplier_ledger(array $f): array
    {
        $s = Supplier::withTrashed()->findOrFail($f['supplier_id']);
        $rows = $this->ledgerRows('supplier_ledger_entries', 'supplier_id', $s->id, $f, false);

        return ['columns' => ['date' => 'मिति', 'type' => 'प्रकार', 'narration' => 'विवरण', 'debit' => 'नामे (भुक्तानी)', 'credit' => 'जम्मा (खरिद)', 'balance' => 'तिर्न बाँकी'], 'rows' => $rows, 'note' => "{$s->name} — हालको बाँकी: " . Money::format($s->current_balance)];
    }

    private function r_payment_collection(array $f): array
    {
        $rows = DB::table('customer_payments')->join('customers', 'customers.id', '=', 'customer_payments.customer_id')
            ->whereNull('customer_payments.reversed_at')
            ->whereBetween('customer_payments.payment_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->when($f['customer_id'] ?? null, fn ($q, $c) => $q->where('customer_payments.customer_id', $c))
            ->orderBy('customer_payments.payment_date')
            ->get(['customer_payments.*', 'customers.name as customer'])
            ->map(fn ($r) => ['date' => NepaliDate::format($r->payment_date), 'receipt' => $r->receipt_no, 'customer' => $r->customer, 'method' => strtoupper($r->method), 'reference' => $r->reference, 'amount' => $r->amount])->all();

        return $this->withTotals($rows, ['date' => 'मिति', 'receipt' => 'Receipt नं', 'customer' => 'ग्राहक', 'method' => 'माध्यम', 'reference' => 'Reference', 'amount' => 'रकम'], ['amount']);
    }

    // ───────────────────────── हिसाब ─────────────────────────

    private function r_expense(array $f): array
    {
        $rows = DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->where('expenses.status', 'approved')->whereNull('expenses.deleted_at')
            ->whereBetween('expenses.expense_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->orderBy('expenses.expense_date')
            ->get(['expenses.*', 'expense_categories.name_np as cat_np', 'expense_categories.name as cat'])
            ->map(fn ($r) => ['date' => NepaliDate::format($r->expense_date), 'no' => $r->expense_no, 'category' => $r->cat_np ?: $r->cat, 'method' => strtoupper($r->method), 'description' => $r->description, 'amount' => $r->amount])->all();
        $out = $this->withTotals($rows, ['date' => 'मिति', 'no' => 'नं', 'category' => 'शीर्षक', 'method' => 'माध्यम', 'description' => 'विवरण', 'amount' => 'रकम'], ['amount']);
        $byCat = [];
        foreach ($rows as $r) {
            $byCat[$r['category']] = Money::add($byCat[$r['category']] ?? '0', $r['amount']);
        }
        $out['note'] = 'शीर्षकअनुसार: ' . implode(' | ', array_map(fn ($k, $v) => "{$k}: " . Money::format($v), array_keys($byCat), $byCat));

        return $out;
    }

    private function sumAccount(string $code, array $f, bool $creditNature): string
    {
        $r = DB::table('transaction_lines')->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->join('accounts', 'accounts.id', '=', 'transaction_lines.account_id')->where('accounts.code', $code)
            ->whereBetween('transactions.transaction_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->selectRaw('COALESCE(SUM(transaction_lines.debit),0) d, COALESCE(SUM(transaction_lines.credit),0) c')->first();

        return Money::round($creditNature ? Money::sub($r->c, $r->d) : Money::sub($r->d, $r->c));
    }

    private function r_profit_loss(array $f): array
    {
        $sales = $this->sumAccount(Account::SALES, $f, true);
        $returns = $this->sumAccount(Account::SALES_RETURN, $f, false);
        $netSales = Money::round(Money::sub($sales, $returns));
        $cogs = $this->sumAccount(Account::COGS, $f, false);
        $gross = Money::round(Money::sub($netSales, $cogs));
        $gain = $this->sumAccount(Account::INVENTORY_GAIN, $f, true);
        $loss = $this->sumAccount(Account::INVENTORY_LOSS, $f, false);
        $exp = $this->sumAccount(Account::EXPENSE, $f, false);
        $net = Money::round(Money::sub(Money::add($gross, $gain), Money::add($loss, $exp)));
        $discount = DB::table('sales')->where('status', 'completed')->whereBetween('sale_date', [$f['from'], $f['to']])->selectRaw('COALESCE(SUM(item_discount + bill_discount),0) d')->value('d');

        $rows = [
            ['item' => 'बिक्री (VAT र छुट बाहेक)', 'amount' => $sales],
            ['item' => '(−) Sales Return', 'amount' => $returns],
            ['item' => '= खुद बिक्री', 'amount' => $netSales],
            ['item' => '(−) बेचिएको सामानको लागत (COGS)', 'amount' => $cogs],
            ['item' => '= कुल नाफा (Gross Profit)', 'amount' => $gross],
            ['item' => '(+) Stock बढी भेटिएको (Adjustment)', 'amount' => $gain],
            ['item' => '(−) बिग्रिएको / हराएको / कम भेटिएको Stock', 'amount' => $loss],
            ['item' => '(−) संचालन खर्च (स्वीकृत)', 'amount' => $exp],
            ['item' => '= खुद नाफा (Net Profit)', 'amount' => $net],
        ];

        return ['columns' => ['item' => 'विवरण', 'amount' => 'रकम'], 'rows' => $rows, 'note' => 'यस अवधिमा दिइएको छुट: ' . Money::format($discount) . ' (बिक्री रकममा पहिले नै घटाइएको)। COGS = बिक्री भएका सामानको वास्तविक औसत लागत।'];
    }

    private function bookRows(array $codes, array $f): array
    {
        $ids = Account::query()->whereIn('code', $codes)->pluck('id');
        $opening = DB::table('transaction_lines')->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->whereIn('account_id', $ids)->where('transactions.transaction_date', '<', $f['from']->toDateString())
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit),0) b')->value('b');
        $rows = [['date' => '', 'voucher' => '', 'account' => '', 'narration' => 'सुरुको मौज्दात', 'in' => '', 'out' => '', 'balance' => Money::round($opening)]];
        $bal = Money::s($opening);
        $lines = DB::table('transaction_lines')->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->join('accounts', 'accounts.id', '=', 'transaction_lines.account_id')
            ->whereIn('account_id', $ids)->whereBetween('transactions.transaction_date', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->orderBy('transactions.transaction_date')->orderBy('transactions.id')
            ->get(['transactions.transaction_date', 'transactions.voucher_no', 'transactions.narration', 'accounts.name_np', 'transaction_lines.debit', 'transaction_lines.credit']);
        $in = '0';
        $out = '0';
        foreach ($lines as $l) {
            $bal = Money::add($bal, Money::sub($l->debit, $l->credit));
            $in = Money::add($in, $l->debit);
            $out = Money::add($out, $l->credit);
            $rows[] = ['date' => NepaliDate::format($l->transaction_date), 'voucher' => $l->voucher_no, 'account' => $l->name_np, 'narration' => $l->narration, 'in' => $l->debit, 'out' => $l->credit, 'balance' => Money::round($bal)];
        }

        return ['columns' => ['date' => 'मिति', 'voucher' => 'Voucher', 'account' => 'खाता', 'narration' => 'विवरण', 'in' => 'आम्दानी', 'out' => 'खर्च/भुक्तानी', 'balance' => 'मौज्दात'], 'rows' => $rows, 'totals' => ['in' => Money::round($in), 'out' => Money::round($out), 'balance' => Money::round($bal)]];
    }

    private function r_cash_book(array $f): array
    {
        return $this->bookRows([Account::CASH], $f);
    }

    private function r_bank_book(array $f): array
    {
        return $this->bookRows([Account::BANK, Account::QR], $f);
    }

    private function r_daily_summary(array $f): array
    {
        $days = [];
        $add = function (string $date, string $col, $amt) use (&$days) {
            $days[$date] ??= ['date' => $date, 'cash_sales' => '0', 'credit_sales' => '0', 'collections' => '0', 'refunds' => '0', 'supplier_payments' => '0', 'expenses' => '0'];
            $days[$date][$col] = Money::add($days[$date][$col], $amt);
        };
        foreach ($this->salesBase($f)->selectRaw('DATE(sale_date) d, SUM(paid_amount) paid, SUM(due_amount) due')->groupByRaw('DATE(sale_date)')->get() as $r) {
            $add($r->d, 'cash_sales', $r->paid);
            $add($r->d, 'credit_sales', $r->due);
        }
        $range = [$f['from']->toDateString(), $f['to']->toDateString()];
        foreach (DB::table('customer_payments')->whereNull('reversed_at')->whereBetween('payment_date', $range)->selectRaw('payment_date d, SUM(amount) a')->groupBy('payment_date')->get() as $r) {
            $add(Carbon::parse($r->d)->toDateString(), 'collections', $r->a);
        }
        foreach (DB::table('sales_returns')->where('status', 'approved')->where('settlement', 'refund')->whereBetween('return_date', $range)->selectRaw('return_date d, SUM(total) a')->groupBy('return_date')->get() as $r) {
            $add(Carbon::parse($r->d)->toDateString(), 'refunds', $r->a);
        }
        foreach (DB::table('supplier_payments')->whereNull('reversed_at')->whereBetween('payment_date', $range)->selectRaw('payment_date d, SUM(amount) a')->groupBy('payment_date')->get() as $r) {
            $add(Carbon::parse($r->d)->toDateString(), 'supplier_payments', $r->a);
        }
        foreach (DB::table('expenses')->where('status', 'approved')->whereNull('deleted_at')->whereBetween('expense_date', $range)->selectRaw('expense_date d, SUM(amount) a')->groupBy('expense_date')->get() as $r) {
            $add(Carbon::parse($r->d)->toDateString(), 'expenses', $r->a);
        }
        ksort($days);
        $rows = array_map(function ($r) {
            $r['net'] = Money::round(Money::sub(Money::add($r['cash_sales'], $r['collections']), Money::add($r['refunds'], $r['supplier_payments'], $r['expenses'])));
            $r['date'] = NepaliDate::format($r['date']);

            return $r;
        }, array_values($days));

        $out = $this->withTotals($rows, ['date' => 'मिति', 'cash_sales' => 'बिक्रीमा प्राप्त', 'credit_sales' => 'उधारो बिक्री', 'collections' => 'उधारो असुली', 'refunds' => 'फिर्ता दिएको', 'supplier_payments' => 'Supplier भुक्तानी', 'expenses' => 'खर्च', 'net' => 'खुद नगद प्रवाह'], ['cash_sales', 'credit_sales', 'collections', 'refunds', 'supplier_payments', 'expenses', 'net']);
        $out['note'] = 'उधारो बिक्री नगद होइन — त्यसैले खुद नगद प्रवाहमा जोडिँदैन।';

        return $out;
    }

    private function r_vat(array $f): array
    {
        $out = $this->sumAccount(Account::VAT_PAYABLE, $f, true);
        $in = $this->sumAccount(Account::VAT_RECEIVABLE, $f, false);
        $taxableSales = DB::table('sales')->where('status', 'completed')->whereBetween('sale_date', [$f['from'], $f['to']])->sum('taxable_amount');
        $taxablePurchase = DB::table('purchases')->where('status', 'confirmed')->whereBetween('purchase_date', [$f['from']->toDateString(), $f['to']->toDateString()])->where('vat_amount', '>', 0)->sum('taxable_amount');
        $rows = [
            ['item' => 'करयोग्य बिक्री', 'amount' => Money::round($taxableSales)],
            ['item' => 'बिक्रीमा VAT (Output, return घटाएर)', 'amount' => $out],
            ['item' => 'करयोग्य खरिद', 'amount' => Money::round($taxablePurchase)],
            ['item' => 'खरिदमा VAT (Input, return घटाएर)', 'amount' => $in],
            ['item' => 'तिर्नुपर्ने VAT (Output − Input)', 'amount' => Money::round(Money::sub($out, $in))],
        ];

        return ['columns' => ['item' => 'विवरण', 'amount' => 'रकम'], 'rows' => $rows];
    }
}
