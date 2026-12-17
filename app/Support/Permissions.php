<?php

namespace App\Support;

/**
 * सबै permission को एक मात्र सूची (Seeder र Role screen दुवैले प्रयोग गर्छन्)।
 * नाम ढाँचा: resource.action
 */
final class Permissions
{
    public const CRUD_RESOURCES = [
        'user' => 'प्रयोगकर्ता',
        'role' => 'Role',
        'category' => 'Category',
        'subcategory' => 'Subcategory',
        'brand' => 'Brand',
        'unit' => 'Unit',
        'customer_group' => 'ग्राहक समूह',
        'expense_category' => 'खर्च शीर्षक',
        'account' => 'खाता (Account)',
        'fiscal_year' => 'आर्थिक वर्ष',
        'product' => 'सामान',
        'customer' => 'ग्राहक',
        'supplier' => 'Supplier',
        'purchase' => 'खरिद',
        'purchase_return' => 'खरिद फिर्ता',
        'supplier_payment' => 'Supplier भुक्तानी',
        'sale' => 'बिक्री',
        'sales_return' => 'बिक्री फिर्ता',
        'customer_payment' => 'ग्राहक असुली',
        'stock_adjustment' => 'Stock Adjustment',
        'stock_movement' => 'Stock Ledger',
        'expense' => 'खर्च',
        'audit_log' => 'Audit Log',
    ];

    public const SPECIAL = [
        'setting.manage' => 'पसल सेटिङ परिवर्तन',
        'pos.access' => 'POS प्रयोग',
        'product.edit_price' => 'सामानको मूल्य परिवर्तन',
        'product.view_cost' => 'खरिद मूल्य / लागत हेर्ने',
        'product.import' => 'सामान Import',
        'product.export' => 'सामान Export',
        'purchase.confirm' => 'खरिद Confirm',
        'purchase.cancel' => 'खरिद Cancel',
        'sale.cancel' => 'बिक्री Cancel',
        'sale.credit' => 'उधारो बिक्री',
        'sale.edit_price' => 'POS मा मूल्य बदल्ने',
        'sale.below_min_price' => 'न्यूनतम मूल्यभन्दा तल बेच्ने',
        'sale.use_wholesale' => 'थोक मूल्यमा बेच्ने',
        'sale.reprint' => 'पुरानो बिल Reprint',
        'sale.view_all' => 'अरूको बिक्री पनि हेर्ने',
        'sales_return.approve' => 'बिक्री फिर्ता स्वीकृत',
        'customer.credit_override' => 'उधारो सीमा नाघ्ने स्वीकृति',
        'customer_payment.reverse' => 'असुली उल्टाउने',
        'supplier_payment.reverse' => 'Supplier भुक्तानी उल्टाउने',
        'stock_adjustment.approve' => 'Stock Adjustment स्वीकृत',
        'expense.approve' => 'खर्च स्वीकृत / Cancel',
        'report.sales' => 'बिक्री Report',
        'report.own_sales' => 'आफ्नो बिक्री Report मात्र',
        'report.purchase' => 'खरिद Report',
        'report.stock' => 'Stock Report',
        'report.party' => 'ग्राहक/Supplier Report',
        'report.financial' => 'आर्थिक Report (नाफा, Cash Book)',
        'dashboard.financial' => 'Dashboard मा नाफा/बाँकी हेर्ने',
        'notifications.receive' => 'Alert / Notification पाउने',
    ];

    public static function all(): array
    {
        $out = [];
        foreach (self::CRUD_RESOURCES as $r => $label) {
            foreach (['view' => 'हेर्ने', 'create' => 'थप्ने', 'update' => 'सम्पादन', 'delete' => 'हटाउने/निष्क्रिय'] as $a => $al) {
                $out["{$r}.{$a}"] = "{$label} — {$al}";
            }
        }

        return $out + self::SPECIAL;
    }

    /** Default role → permission */
    public static function roleMatrix(): array
    {
        $all = array_keys(self::all());
        $pick = fn (array $patterns) => array_values(array_filter($all, function ($p) use ($patterns) {
            foreach ($patterns as $pat) {
                if (fnmatch($pat, $p)) {
                    return true;
                }
            }

            return false;
        }));

        return [
            'Super Admin' => $all,
            'Shop Owner / Manager' => $pick([
                'setting.manage', 'pos.access', 'category.*', 'subcategory.*', 'brand.*', 'unit.*', 'customer_group.*',
                'expense_category.*', 'account.view', 'fiscal_year.view', 'product.*', 'customer.*', 'supplier.*',
                'purchase.*', 'purchase_return.*', 'supplier_payment.*', 'sale.*', 'sales_return.*', 'customer_payment.*',
                'stock_adjustment.*', 'stock_movement.view', 'expense.*', 'audit_log.view', 'report.*', 'dashboard.financial',
                'notifications.receive', 'user.view',
            ]),
            'Sales Staff' => $pick([
                'pos.access', 'product.view', 'customer.view', 'customer.create', 'sale.view', 'sale.create', 'sale.credit',
                'sales_return.view', 'sales_return.create', 'customer_payment.view', 'customer_payment.create', 'report.own_sales',
            ]),
            'Store Keeper' => $pick([
                'product.view', 'product.create', 'product.update', 'category.*', 'subcategory.*', 'brand.*', 'unit.view',
                'supplier.view', 'purchase.view', 'purchase.create', 'purchase.update', 'purchase_return.view', 'purchase_return.create',
                'stock_adjustment.view', 'stock_adjustment.create', 'stock_adjustment.update', 'stock_movement.view', 'report.stock',
                'notifications.receive',
            ]),
            'Accountant' => $pick([
                'account.view', 'fiscal_year.view', 'product.view', 'product.view_cost', 'customer.view', 'supplier.view',
                'purchase.view', 'purchase_return.view', 'supplier_payment.*', 'sale.view', 'sale.view_all', 'sales_return.view',
                'customer_payment.*', 'expense.view', 'expense.create', 'expense.update', 'expense_category.view',
                'stock_movement.view', 'report.*', 'dashboard.financial',
            ]),
        ];
    }
}
