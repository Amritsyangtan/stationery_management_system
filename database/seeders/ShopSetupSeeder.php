<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\ExpenseCategory;
use App\Models\FiscalYear;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\NepaliDate;
use Illuminate\Database\Seeder;

/**
 * पसल चलाउन चाहिने आधारभूत master data। दोहोर्याएर चलाउँदा duplicate हुँदैन।
 */
class ShopSetupSeeder extends Seeder
{
    public function run(): void
    {
        // Settings (पहिले नै भएको मान नछुने)
        $defaults = [
            'shop_name' => 'My Stationery Shop', 'shop_name_np' => 'मेरो स्टेशनरी पसल', 'shop_address' => '', 'shop_phone' => '',
            'invoice_prefix' => 'INV', 'invoice_start_number' => 1, 'vat_enabled' => false, 'vat_rate' => 13, 'currency' => 'NPR',
            'default_print_format' => 'thermal', 'thermal_width' => '80', 'show_logo_thermal' => false, 'nepali_digits_in_print' => true,
            'invoice_footer' => 'धन्यवाद! फेरि पाल्नुहोला। बेचेको सामान बिल बिना फिर्ता हुँदैन।',
            'terms_conditions' => "१. बेचेको सामान ७ दिनभित्र बिलसहित मात्र फिर्ता हुन्छ।\n२. उधारो रकम तोकिएको अवधिभित्र तिर्नुहोला।",
            'backup_keep_days' => 30,
        ];
        foreach ($defaults as $k => $v) {
            if (! Setting::query()->where('key', $k)->exists()) {
                Setting::set($k, $v, 'shop');
            }
        }

        // आर्थिक वर्ष (चालु र अर्को)
        [$y, $m] = NepaliDate::toBs(today());
        $start = $m >= 4 ? $y : $y - 1;
        foreach ([$start, $start + 1] as $i => $fyStart) {
            [$from, $to] = NepaliDate::fiscalYearRange($fyStart);
            FiscalYear::query()->firstOrCreate(
                ['name' => sprintf('%03d/%03d', $fyStart % 1000, ($fyStart + 1) % 1000)],
                ['start_date' => $from->toDateString(), 'end_date' => $to->toDateString(), 'is_active' => $i === 0]
            );
        }

        // Chart of accounts
        $accounts = [
            [Account::CASH, 'Cash in Hand', 'नगद', 'asset', true, false],
            [Account::BANK, 'Bank', 'बैंक', 'asset', false, true],
            [Account::QR, 'QR / Wallet', 'QR / वालेट', 'asset', false, true],
            [Account::RECEIVABLE, 'Customer Receivable', 'ग्राहकबाट लिनुपर्ने', 'asset', false, false],
            [Account::INVENTORY, 'Inventory', 'मौज्दात (Stock)', 'asset', false, false],
            [Account::VAT_RECEIVABLE, 'VAT Receivable (Input)', 'खरिदमा तिरेको VAT', 'asset', false, false],
            [Account::PAYABLE, 'Supplier Payable', 'Supplier लाई तिर्नुपर्ने', 'liability', false, false],
            [Account::VAT_PAYABLE, 'VAT Payable (Output)', 'बिक्रीमा उठाएको VAT', 'liability', false, false],
            [Account::OPENING_EQUITY, 'Opening Balance Equity', 'सुरुको पूँजी', 'equity', false, false],
            [Account::SALES, 'Sales', 'बिक्री', 'income', false, false],
            [Account::SALES_RETURN, 'Sales Return', 'बिक्री फिर्ता', 'income', false, false],
            [Account::INVENTORY_GAIN, 'Inventory Gain', 'Stock बढी', 'income', false, false],
            [Account::COGS, 'Cost of Goods Sold', 'बेचिएको सामानको लागत', 'expense', false, false],
            [Account::INVENTORY_LOSS, 'Inventory Loss', 'Stock नोक्सान', 'expense', false, false],
            [Account::EXPENSE, 'Operating Expenses', 'संचालन खर्च', 'expense', false, false],
        ];
        foreach ($accounts as [$code, $name, $np, $type, $cash, $bank]) {
            Account::query()->firstOrCreate(['code' => $code], ['name' => $name, 'name_np' => $np, 'type' => $type, 'is_cash' => $cash, 'is_bank' => $bank, 'is_system' => true]);
        }

        // Units
        $units = [
            ['Piece', 'पिस', 'pcs', false], ['Packet', 'प्याकेट', 'pkt', false], ['Box', 'बक्स', 'box', false],
            ['Dozen', 'दर्जन', 'doz', false], ['Ream', 'रिम', 'ream', false], ['Bundle', 'बन्डल', 'bdl', false],
            ['Set', 'सेट', 'set', false], ['Carton', 'कार्टुन', 'ctn', false], ['Kg', 'केजी', 'kg', true],
            ['Meter', 'मिटर', 'm', true], ['Sheet', 'पाना', 'sheet', false],
        ];
        foreach ($units as [$n, $np, $short, $dec]) {
            Unit::query()->firstOrCreate(['short_name' => $short], ['name' => $n, 'name_np' => $np, 'allows_decimal' => $dec]);
        }
        // सामान्य conversion सुझाव (product बनाउँदा auto-fill)
        $u = Unit::query()->pluck('id', 'short_name');
        foreach ([['doz', 'pcs', 12], ['ream', 'sheet', 500]] as [$from, $to, $f]) {
            UnitConversion::query()->firstOrCreate(['from_unit_id' => $u[$from], 'to_unit_id' => $u[$to]], ['factor' => $f]);
        }

        // Categories
        foreach ([
            ['Copy / Notebook', 'कपी / नोटबुक'], ['Pen / Pencil', 'कलम / पेन्सिल'], ['Paper', 'कागज'], ['Files / Folders', 'फाइल / फोल्डर'],
            ['Art & Craft Materials', 'कला सामग्री'], ['School Supplies', 'विद्यालय सामग्री'], ['Office Supplies', 'कार्यालय सामग्री'],
            ['Printing Materials', 'छपाइ सामग्री'], ['Computer Accessories', 'कम्प्युटर सामग्री'], ['Other Stationery', 'अन्य'],
        ] as [$n, $np]) {
            Category::query()->firstOrCreate(['name' => $n], ['name_np' => $np]);
        }

        // ग्राहक समूह (उधारो खाता)
        foreach ([
            [CustomerGroup::STUDENT, 'Student', 'विद्यार्थी', true, 2000, 'retail', 30],
            [CustomerGroup::TEACHER, 'Teacher', 'शिक्षक', true, 10000, 'retail', 30],
            [CustomerGroup::SCHOOL, 'School / Institution', 'विद्यालय / संस्था', true, 200000, 'wholesale', 60],
            [CustomerGroup::REGULAR, 'Regular Customer', 'नियमित ग्राहक', true, 5000, 'retail', 30],
            [CustomerGroup::WALKIN, 'Walk-in', 'Walk-in (नगद)', false, 0, 'retail', 0],
        ] as [$code, $n, $np, $credit, $limit, $tier, $days]) {
            CustomerGroup::query()->firstOrCreate(['code' => $code], [
                'name' => $n, 'name_np' => $np, 'allow_credit' => $credit, 'default_credit_limit' => $limit,
                'default_price_tier' => $tier, 'credit_days' => $days, 'is_system' => true,
            ]);
        }

        // खर्च शीर्षक
        foreach ([
            ['Shop Rent', 'पसल भाडा'], ['Electricity', 'बिजुली'], ['Internet', 'इन्टरनेट'], ['Salary', 'तलब'],
            ['Transportation', 'ढुवानी'], ['Maintenance', 'मर्मत'], ['Packaging', 'प्याकेजिङ'], ['Miscellaneous', 'विविध'],
        ] as [$n, $np]) {
            ExpenseCategory::query()->firstOrCreate(['name' => $n], ['name_np' => $np]);
        }
    }
}
