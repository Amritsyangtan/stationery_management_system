<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Money;

/**
 * Unit ⇄ Base Unit रूपान्तरण।
 * उदाहरण (Base = Piece): Dozen = 12, Packet = 10, Box = 120, Carton = 1200
 */
class UnitConverter
{
    public function productUnit(Product $product, int $unitId): ProductUnit
    {
        $pu = $product->relationLoaded('units')
            ? $product->units->firstWhere('unit_id', $unitId)
            : ProductUnit::query()->where('product_id', $product->id)->where('unit_id', $unitId)->first();

        if (! $pu) {
            throw new BusinessException("'{$product->name}' को लागि यो unit तोकिएको छैन।");
        }

        return $pu;
    }

    public function toBase(Product $product, int $unitId, mixed $qty): string
    {
        if (Money::cmp($qty, 0) <= 0) {
            throw new BusinessException("'{$product->name}' को मात्रा ० भन्दा बढी हुनुपर्छ।");
        }
        $pu = $this->productUnit($product, $unitId);
        $base = Money::round(Money::mul($qty, $pu->conversion_factor), 3);

        $allowsDecimal = (bool) ($product->baseUnit?->allows_decimal ?? false);
        if (! $allowsDecimal && ! Money::isWhole($base)) {
            throw new BusinessException("'{$product->name}' को मात्रा मिलेन: {$qty} × {$pu->conversion_factor} = {$base} (base unit पूर्णांक हुनुपर्छ)।");
        }

        return $base;
    }

    /** २४०५ पिस → "२ कार्टुन, ४ प्याकेट, ५ पिस" (ठूलो unit बाट तोड्ने) */
    public function breakdown(Product $product, mixed $baseQty): string
    {
        $units = $product->relationLoaded('units') ? $product->units : $product->units()->with('unit')->get();
        $units = $units->sortByDesc(fn ($u) => (float) $u->conversion_factor)->values();
        $remaining = Money::s($baseQty);
        $neg = Money::cmp($remaining, 0) < 0;
        if ($neg) {
            $remaining = Money::sub(0, $remaining);
        }
        if (Money::isZero($remaining)) {
            return '०';
        }
        $parts = [];
        foreach ($units as $u) {
            $f = Money::s($u->conversion_factor);
            if (Money::cmp($f, 0) <= 0) {
                continue;
            }
            $isLast = $u->is_base || Money::cmp($f, 1) === 0;
            $count = $isLast ? $remaining : bcdiv($remaining, $f, 0);
            if (Money::cmp($count, 0) > 0) {
                $label = $u->unit?->name_np ?: $u->unit?->name;
                $parts[] = rtrim(rtrim(Money::round($count, 3), '0'), '.') . ' ' . $label;
                $remaining = Money::sub($remaining, Money::mul($count, $f));
            }
            if (Money::isZero($remaining)) {
                break;
            }
        }

        return ($neg ? '-' : '') . (implode(', ', $parts) ?: '0');
    }
}
