<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Stock को एक मात्र ढोका। हरेक परिवर्तन stock_movements मा record हुन्छ।
 * सबै method DB transaction भित्र, lock गरिएको product सँग मात्र बोलाउनुपर्छ।
 * Costing: Moving Weighted Average (प्रति base unit)।
 */
class StockService
{
    public function __construct(private UnitConverter $converter)
    {
    }

    /** Product हरू id क्रममा lock (deadlock नहोस्) */
    public function lock(array $productIds): Collection
    {
        $this->assertInTransaction();
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        sort($ids);

        return Product::query()->with(['units.unit', 'baseUnit'])->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function in(Product $p, mixed $qty, mixed $unitCost, string $type, ?Model $ref, $date, ?string $note = null): StockMovement
    {
        $this->assertInTransaction();
        $qty = Money::round($qty, 3);
        if (Money::cmp($qty, 0) <= 0) {
            throw new BusinessException('Stock थप्ने मात्रा ० भन्दा बढी हुनुपर्छ।');
        }
        $cost = Money::round($unitCost, 4);
        $cur = Money::s($p->current_stock);
        $newStock = Money::round(Money::add($cur, $qty), 3);

        $newAvg = Money::cmp($cur, 0) <= 0
            ? $cost
            : Money::round(Money::div(Money::add(Money::mul($cur, $p->avg_cost), Money::mul($qty, $cost)), $newStock), 4);

        return $this->record($p, $type, $qty, '0', $cost, $newStock, $newAvg, $ref, $date, $note);
    }

    /**
     * @param  string|null  $reverseCost  Purchase cancel/return मा मूल landed cost दिने — WAC बाट हटाइन्छ।
     */
    public function out(Product $p, mixed $qty, string $type, ?Model $ref, $date, ?string $reverseCost = null, ?string $note = null): StockMovement
    {
        $this->assertInTransaction();
        $qty = Money::round($qty, 3);
        if (Money::cmp($qty, 0) <= 0) {
            throw new BusinessException('Stock घटाउने मात्रा ० भन्दा बढी हुनुपर्छ।');
        }
        $cur = Money::s($p->current_stock);
        if (Money::cmp($cur, $qty) < 0) {
            throw new BusinessException(sprintf(
                "'%s' को stock पुगेन। चाहिएको: %s, उपलब्ध: %s",
                $p->name,
                $this->converter->breakdown($p, $qty),
                $this->converter->breakdown($p, $cur)
            ));
        }
        $newStock = Money::round(Money::sub($cur, $qty), 3);
        $avg = Money::s($p->avg_cost);
        $cost = $avg;

        if ($reverseCost !== null) {
            $cost = Money::round($reverseCost, 4);
            if (Money::cmp($newStock, 0) > 0) {
                $calc = Money::div(Money::sub(Money::mul($cur, $avg), Money::mul($qty, $cost)), $newStock);
                $avg = Money::cmp($calc, 0) > 0 ? Money::round($calc, 4) : $avg;
            }
        }

        return $this->record($p, $type, '0', $qty, $cost, $newStock, $avg, $ref, $date, $note);
    }

    public function availableBase(Product $p): string
    {
        return Money::s($p->current_stock);
    }

    /** current_stock (cache) र movement जोड नमिलेका product */
    public function reconcile(bool $fix = false): array
    {
        $issues = [];
        $sums = StockMovement::query()->selectRaw('product_id, SUM(qty_in) - SUM(qty_out) as bal')->groupBy('product_id')->pluck('bal', 'product_id');
        foreach (Product::withTrashed()->get(['id', 'name', 'current_stock']) as $p) {
            $ledger = Money::round($sums[$p->id] ?? 0, 3);
            if (Money::cmp($ledger, Money::round($p->current_stock, 3)) !== 0) {
                $issues[] = "{$p->name}: cache {$p->current_stock}, ledger {$ledger}";
                if ($fix) {
                    Product::withTrashed()->whereKey($p->id)->update(['current_stock' => $ledger]);
                }
            }
        }

        return $issues;
    }

    private function record(Product $p, string $type, string $in, string $out, string $cost, string $newStock, string $newAvg, ?Model $ref, $date, ?string $note): StockMovement
    {
        $m = StockMovement::query()->create([
            'product_id' => $p->id,
            'movement_date' => $date ?? now(),
            'type' => $type,
            'qty_in' => $in,
            'qty_out' => $out,
            'unit_cost' => $cost,
            'balance_after' => $newStock,
            'avg_cost_after' => $newAvg,
            'reference_type' => $ref?->getMorphClass(),
            'reference_id' => $ref?->getKey(),
            'note' => $note ? mb_substr($note, 0, 250) : null,
            'user_id' => auth()->id(),
        ]);

        // model event (audit) नचलोस् — stock को audit stock_movements नै हो
        Product::withTrashed()->whereKey($p->id)->update(['current_stock' => $newStock, 'avg_cost' => $newAvg]);
        $p->current_stock = $newStock;
        $p->avg_cost = $newAvg;

        return $m;
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('StockService DB::transaction भित्र मात्र प्रयोग गर्नुहोस्।');
        }
    }
}
