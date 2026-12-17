<?php

namespace App\Services\Pricing;

use App\Models\Customer;
use App\Models\ProductUnit;
use App\Support\Money;

/**
 * Retail / Wholesale मूल्य छान्ने नियम:
 * 1) POS मा छानिएको tier  2) ग्राहकको tier  3) ग्राहक समूहको default  4) Retail
 * Wholesale मूल्य ० छ वा wholesale_min_qty पुगेन भने Retail लाग्छ।
 */
class PriceResolver
{
    public function tier(?Customer $customer, ?string $requested = null): string
    {
        if (in_array($requested, ['retail', 'wholesale'], true)) {
            return $requested;
        }

        return $customer?->effectivePriceTier() ?? 'retail';
    }

    /** @return array{rate:string, tier:string, note:?string} */
    public function rate(ProductUnit $pu, string $tier, mixed $qty = 1): array
    {
        if ($tier === 'wholesale' && Money::cmp($pu->wholesale_price, 0) > 0) {
            if ($pu->wholesale_min_qty !== null && Money::cmp($qty, $pu->wholesale_min_qty) < 0) {
                return [
                    'rate' => Money::round($pu->retail_price),
                    'tier' => 'retail',
                    'note' => 'थोक मूल्यका लागि कम्तीमा ' . rtrim(rtrim((string) $pu->wholesale_min_qty, '0'), '.') . ' चाहिन्छ',
                ];
            }

            return ['rate' => Money::round($pu->wholesale_price), 'tier' => 'wholesale', 'note' => null];
        }

        return ['rate' => Money::round($pu->retail_price), 'tier' => 'retail', 'note' => $tier === 'wholesale' ? 'थोक मूल्य तोकिएको छैन' : null];
    }
}
