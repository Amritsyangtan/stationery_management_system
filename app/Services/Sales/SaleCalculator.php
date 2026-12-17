<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessException;
use App\Models\Setting;
use App\Support\Money;

/**
 * Bill को हिसाब — POS screen र SaleService दुवैले यही प्रयोग गर्छन् (एउटै स्रोत)।
 * मूल्य VAT बाहेक मानिन्छ। Bill discount line को net अनुपातमा बाँडिन्छ।
 */
class SaleCalculator
{
    /**
     * @param  array<int, array{qty:mixed, rate:mixed, discount?:mixed, vat_applicable?:bool}>  $lines
     * @return array{lines: array, totals: array}
     */
    public function calculate(array $lines, mixed $billDiscount = 0, ?string $vatRate = null): array
    {
        $vatEnabled = (bool) Setting::get('vat_enabled', false);
        $vatRate = $vatEnabled ? Money::s($vatRate ?? Setting::get('vat_rate', 13)) : '0';

        $out = [];
        $sumNet = '0';
        foreach ($lines as $i => $l) {
            $gross = Money::round(Money::mul($l['qty'], $l['rate']));
            $disc = Money::round($l['discount'] ?? 0);
            if (Money::cmp($disc, 0) < 0 || Money::cmp($disc, $gross) > 0) {
                throw new BusinessException('Line discount रकमभन्दा बढी वा ऋणात्मक हुन सक्दैन।');
            }
            $net = Money::round(Money::sub($gross, $disc));
            $sumNet = Money::add($sumNet, $net);
            $out[$i] = array_merge($l, ['gross' => $gross, 'discount' => $disc, 'net' => $net]);
        }

        $billDiscount = Money::round($billDiscount);
        if (Money::cmp($billDiscount, 0) < 0 || Money::cmp($billDiscount, $sumNet) > 0) {
            throw new BusinessException('Bill discount कुल रकमभन्दा बढी हुन सक्दैन।');
        }

        $totals = ['subtotal' => '0', 'item_discount' => '0', 'bill_discount' => $billDiscount, 'taxable_amount' => '0', 'non_taxable_amount' => '0', 'vat_amount' => '0', 'grand_total' => '0', 'vat_rate' => $vatRate];
        $allocated = '0';
        $keys = array_keys($out);
        $lastKey = end($keys);

        foreach ($out as $i => $l) {
            if ($i === $lastKey) {
                $share = Money::round(Money::sub($billDiscount, $allocated));
            } else {
                $share = Money::isZero($sumNet) ? '0.00' : Money::round(Money::div(Money::mul($billDiscount, $l['net']), $sumNet));
                $allocated = Money::add($allocated, $share);
            }
            $base = Money::round(Money::sub($l['net'], $share));
            $vatable = $vatEnabled && ($l['vat_applicable'] ?? false);
            $vat = $vatable ? Money::round(Money::div(Money::mul($base, $vatRate), 100)) : '0.00';

            $out[$i]['bill_discount_share'] = $share;
            $out[$i]['taxable_amount'] = $vatable ? $base : '0.00';
            $out[$i]['vat_amount'] = $vat;
            $out[$i]['line_total'] = Money::round(Money::add($base, $vat));

            $totals['subtotal'] = Money::add($totals['subtotal'], $l['gross']);
            $totals['item_discount'] = Money::add($totals['item_discount'], $l['discount']);
            $totals[$vatable ? 'taxable_amount' : 'non_taxable_amount'] = Money::add($totals[$vatable ? 'taxable_amount' : 'non_taxable_amount'], $base);
            $totals['vat_amount'] = Money::add($totals['vat_amount'], $vat);
            $totals['grand_total'] = Money::add($totals['grand_total'], $out[$i]['line_total']);
        }

        foreach (['subtotal', 'item_discount', 'taxable_amount', 'non_taxable_amount', 'vat_amount', 'grand_total'] as $k) {
            $totals[$k] = Money::round($totals[$k]);
        }

        return ['lines' => $out, 'totals' => $totals];
    }
}
