<?php

namespace App\Services\Printing;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SalesReturn;
use App\Models\Setting;
use App\Support\Money;
use App\Support\NepaliDate;
use App\Support\NepaliNumber;
use Mpdf\Mpdf;

/**
 * A4 र 80mm दुवै एउटै data बाट बन्छन् — दुई ठाउँमा फरक हिसाब हुँदैन।
 * A4: HTML print preview वा mPDF (PDF download)। 80mm: HTML + browser print।
 */
class InvoiceRenderer
{
    public function shop(): array
    {
        $logo = Setting::get('shop_logo');

        return [
            'name' => Setting::get('shop_name', 'Stationery Shop'),
            'name_np' => Setting::get('shop_name_np'),
            'address' => Setting::get('shop_address'),
            'phone' => Setting::get('shop_phone'),
            'email' => Setting::get('shop_email'),
            'pan' => Setting::get('pan_number'),
            'vat_no' => Setting::get('vat_number'),
            'reg_no' => Setting::get('registration_number'),
            'logo_path' => $logo ? storage_path('app/public/' . $logo) : null,
            'logo_url' => $logo ? asset('storage/' . $logo) : null,
            'footer' => Setting::get('invoice_footer', 'धन्यवाद! फेरि पाल्नुहोला।'),
            'terms' => Setting::get('terms_conditions'),
            'nepali_digits' => (bool) Setting::get('nepali_digits_in_print', true),
            'thermal_width' => Setting::get('thermal_width', '80'),
            'show_logo_thermal' => (bool) Setting::get('show_logo_thermal', false),
        ];
    }

    public function saleData(Sale $sale): array
    {
        $sale->loadMissing(['items.product', 'items.unit', 'payments', 'customer.group', 'accountCustomer', 'creator']);
        $shop = $this->shop();
        $nd = $shop['nepali_digits'];
        $methods = ['cash' => 'नगद', 'bank' => 'Bank', 'qr' => 'QR'];

        return [
            'type' => 'sale',
            'shop' => $shop,
            'title' => (Money::cmp($sale->vat_amount, 0) > 0 ? 'TAX INVOICE / कर बीजक' : 'INVOICE / बिल'),
            'number' => $sale->invoice_no,
            'date_bs' => NepaliDate::format($sale->sale_date, $nd),
            'date_ad' => $sale->sale_date->format('Y-m-d'),
            'time' => $sale->sale_date->format('h:i A'),
            'customer' => [
                'name' => $sale->buyerName(),
                'phone' => $sale->customer?->phone,
                'address' => $sale->customer?->address,
                'pan' => $sale->accountCustomer?->pan ?? $sale->customer?->pan,
                'account' => $sale->account_customer_id && $sale->account_customer_id !== $sale->customer_id ? $sale->accountCustomer?->name : null,
            ],
            'items' => $sale->items->map(fn ($i) => [
                'name' => $i->product?->name_np ? $i->product->name_np : $i->product?->name,
                'name_en' => $i->product?->name,
                'qty' => rtrim(rtrim((string) $i->qty, '0'), '.'),
                'unit' => $i->unit?->name_np ?: $i->unit?->short_name,
                'rate' => Money::format($i->rate, $nd, false),
                'discount' => Money::cmp($i->discount, 0) > 0 ? Money::format($i->discount, $nd, false) : '',
                'amount' => Money::format(Money::sub(Money::mul($i->qty, $i->rate), $i->discount), $nd, false),
                'tier' => $i->price_tier,
            ])->all(),
            'totals' => array_filter([
                'कुल रकम (Sub Total)' => Money::format($sale->subtotal, $nd),
                'छुट (Discount)' => Money::cmp(Money::add($sale->item_discount, $sale->bill_discount), 0) > 0 ? '- ' . Money::format(Money::add($sale->item_discount, $sale->bill_discount), $nd) : null,
                'करयोग्य रकम (Taxable)' => Money::cmp($sale->vat_amount, 0) > 0 ? Money::format($sale->taxable_amount, $nd) : null,
                'VAT' => Money::cmp($sale->vat_amount, 0) > 0 ? Money::format($sale->vat_amount, $nd) : null,
            ]),
            'grand' => Money::format($sale->grand_total, $nd),
            'grand_words' => NepaliNumber::inWords($sale->grand_total),
            'paid' => Money::format($sale->paid_amount, $nd),
            'due' => Money::format($sale->due_amount, $nd),
            'has_due' => Money::cmp($sale->due_amount, 0) > 0,
            'change' => Money::cmp($sale->change_amount, 0) > 0 ? Money::format($sale->change_amount, $nd) : null,
            'tendered' => Money::format($sale->tendered_amount, $nd),
            'methods' => $sale->payments->map(fn ($p) => ($methods[$p->method] ?? $p->method) . ' ' . Money::format($p->amount, $nd))->implode(', ') ?: (Money::cmp($sale->due_amount, 0) > 0 ? 'उधारो' : '-'),
            'account_balance' => $sale->accountCustomer ? Money::format($sale->accountCustomer->current_balance, $nd) : null,
            'tier' => $sale->price_tier === 'wholesale' ? 'थोक' : null,
            'cashier' => $sale->creator?->name,
            'cancelled' => $sale->status === 'cancelled',
            'reprint' => $sale->print_count > 0,
            'notes' => $sale->notes,
        ];
    }

    public function returnData(SalesReturn $ret): array
    {
        $ret->loadMissing(['items.product', 'items.unit', 'sale.customer']);
        $shop = $this->shop();
        $nd = $shop['nepali_digits'];

        return [
            'type' => 'sales_return', 'shop' => $shop, 'title' => 'RETURN RECEIPT / फिर्ता रसिद',
            'number' => $ret->return_no, 'ref' => $ret->sale?->invoice_no,
            'date_bs' => NepaliDate::format($ret->return_date, $nd), 'date_ad' => $ret->return_date->format('Y-m-d'), 'time' => $ret->created_at?->format('h:i A'),
            'customer' => ['name' => $ret->sale?->buyerName(), 'phone' => $ret->sale?->customer?->phone, 'address' => null, 'pan' => null, 'account' => null],
            'items' => $ret->items->map(fn ($i) => [
                'name' => $i->product?->name, 'name_en' => null, 'qty' => rtrim(rtrim((string) $i->qty, '0'), '.'),
                'unit' => $i->unit?->name_np ?: $i->unit?->short_name, 'rate' => '', 'discount' => '',
                'amount' => Money::format(Money::add($i->amount_excl_vat, $i->vat_amount), $nd, false), 'tier' => null,
            ])->all(),
            'totals' => array_filter(['VAT फिर्ता' => Money::cmp($ret->vat_amount, 0) > 0 ? Money::format($ret->vat_amount, $nd) : null]),
            'grand' => Money::format($ret->total, $nd), 'grand_words' => NepaliNumber::inWords($ret->total),
            'paid' => null, 'due' => null, 'has_due' => false, 'change' => null, 'tendered' => null,
            'methods' => $ret->settlement === 'refund' ? 'नगद/Bank फिर्ता (' . $ret->refund_method . ')' : 'ग्राहकको खातामा जम्मा',
            'account_balance' => null, 'tier' => null, 'cashier' => $ret->creator?->name,
            'cancelled' => $ret->status === 'rejected', 'reprint' => false, 'notes' => 'कारण: ' . $ret->reason . ($ret->status === 'pending' ? ' (स्वीकृत हुन बाँकी)' : ''),
        ];
    }

    public function paymentData(CustomerPayment $p): array
    {
        $p->loadMissing('customer');
        $shop = $this->shop();
        $nd = $shop['nepali_digits'];

        return [
            'type' => 'payment', 'shop' => $shop, 'title' => 'PAYMENT RECEIPT / भुक्तानी रसिद',
            'number' => $p->receipt_no, 'ref' => null,
            'date_bs' => NepaliDate::format($p->payment_date, $nd), 'date_ad' => $p->payment_date->format('Y-m-d'), 'time' => $p->created_at?->format('h:i A'),
            'customer' => ['name' => $p->customer?->name, 'phone' => $p->customer?->phone, 'address' => $p->customer?->address, 'pan' => $p->customer?->pan, 'account' => null],
            'items' => [['name' => 'उधारो असुली' . ($p->reference ? " ({$p->reference})" : ''), 'name_en' => null, 'qty' => '', 'unit' => '', 'rate' => '', 'discount' => '', 'amount' => Money::format($p->amount, $nd, false), 'tier' => null]],
            'totals' => [], 'grand' => Money::format($p->amount, $nd), 'grand_words' => NepaliNumber::inWords($p->amount),
            'paid' => null, 'due' => null, 'has_due' => false, 'change' => null, 'tendered' => null,
            'methods' => strtoupper($p->method), 'account_balance' => Money::format($p->customer?->current_balance, $nd),
            'tier' => null, 'cashier' => null, 'cancelled' => (bool) $p->reversed_at, 'reprint' => false, 'notes' => $p->notes,
        ];
    }

    /** ग्राहक / विद्यालयलाई पठाउने खाता विवरण (A4) */
    public function statementData(Customer $c, string $from, string $to): array
    {
        $report = app(\App\Services\Reports\ReportService::class);
        $rows = $report->ledgerRows('customer_ledger_entries', 'customer_id', $c->id, ['from' => \Carbon\Carbon::parse($from)->startOfDay(), 'to' => \Carbon\Carbon::parse($to)->endOfDay()], true);
        $shop = $this->shop();

        return [
            'shop' => $shop, 'customer' => $c->load('group', 'school', 'students'), 'rows' => $rows,
            'from_bs' => NepaliDate::format($from), 'to_bs' => NepaliDate::format($to),
            'balance' => Money::format($c->current_balance, $shop['nepali_digits']),
            'students' => $c->isSchool() ? $c->students()->where('current_balance', '!=', 0)->orderBy('class')->get() : collect(),
        ];
    }

    public function purchaseData(Purchase $purchase): array
    {
        $purchase->loadMissing(['items.product', 'items.unit', 'supplier']);

        return ['shop' => $this->shop(), 'purchase' => $purchase, 'date_bs' => NepaliDate::format($purchase->purchase_date)];
    }

    public function html(array $data, string $format): string
    {
        $view = $format === 'thermal' ? 'print.thermal' : 'print.a4';

        return view($view, ['d' => $data, 'pdf' => false])->render();
    }

    public function pdf(string $view, array $vars, string $filename): \Symfony\Component\HttpFoundation\Response
    {
        $html = view($view, $vars + ['pdf' => true])->render();
        if (! is_dir(storage_path('app/mpdf'))) {
            mkdir(storage_path('app/mpdf'), 0775, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12,
            'default_font' => 'freeserif',
            'tempDir' => storage_path('app/mpdf'),
        ]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->WriteHTML($html);

        return response($mpdf->Output($filename, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }
}
