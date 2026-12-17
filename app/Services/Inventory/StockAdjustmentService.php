<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Support\Authz;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Stock Adjustment (Maker–Checker): Store Keeper ले request → Manager ले approve।
 * Damage / Lost / Count / Correction सबै stock_movements र journal मा जान्छ।
 */
class StockAdjustmentService
{
    public function __construct(private StockService $stock, private UnitConverter $converter, private LedgerService $ledger)
    {
    }

    public function approve(StockAdjustment $adj, User $user): StockAdjustment
    {
        Authz::require($user, 'stock_adjustment.approve', 'Stock adjustment स्वीकृत गर्ने अनुमति छैन।');
        Authz::requireDifferentApprover($user, $adj->created_by);

        return DB::transaction(function () use ($adj, $user) {
            $adj = StockAdjustment::query()->with('items')->lockForUpdate()->findOrFail($adj->id);
            if ($adj->status !== 'pending') {
                throw new BusinessException('यो adjustment पहिले नै निर्णय भइसकेको छ।');
            }
            if ($adj->items->isEmpty()) {
                throw new BusinessException('Adjustment मा सामान छैन।');
            }
            $date = $adj->adjustment_date;
            $products = $this->stock->lock($adj->items->pluck('product_id')->all());
            $gain = '0';
            $loss = '0';

            foreach ($adj->items as $item) {
                $p = $products[$item->product_id];
                $baseQty = $this->converter->toBase($p, $item->unit_id, $item->qty);
                if ($item->direction === 'in') {
                    $cost = Money::cmp($item->unit_cost, 0) > 0 ? Money::s($item->unit_cost) : Money::s($p->avg_cost);
                    $this->stock->in($p, $baseQty, $cost, 'adjust_in', $adj, $date, "{$adj->adjustment_no}: {$adj->reason}");
                    $gain = Money::add($gain, Money::mul($baseQty, $cost));
                } else {
                    $cost = Money::s($p->avg_cost);
                    $type = match ($adj->type) {
                        'damage' => 'damage',
                        'lost' => 'lost',
                        default => 'adjust_out',
                    };
                    $this->stock->out($p, $baseQty, $type, $adj, $date, null, "{$adj->adjustment_no}: {$adj->reason}");
                    $loss = Money::add($loss, Money::mul($baseQty, $cost));
                }
                $item->update(['base_qty' => $baseQty, 'unit_cost' => $cost]);
            }

            $gain = Money::round($gain);
            $loss = Money::round($loss);
            $this->ledger->post($date, $adj, "Stock adjustment {$adj->adjustment_no} ({$adj->type})", [
                ['account' => Account::INVENTORY, 'debit' => $gain],
                ['account' => Account::INVENTORY_GAIN, 'credit' => $gain],
                ['account' => Account::INVENTORY_LOSS, 'debit' => $loss],
                ['account' => Account::INVENTORY, 'credit' => $loss],
            ]);

            $adj->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);

            return $adj;
        });
    }

    public function reject(StockAdjustment $adj, string $reason, User $user): StockAdjustment
    {
        Authz::require($user, 'stock_adjustment.approve');
        if ($adj->status !== 'pending') {
            throw new BusinessException('यो adjustment पहिले नै निर्णय भइसकेको छ।');
        }
        $adj->update(['status' => 'rejected', 'approved_by' => $user->id, 'approved_at' => now(), 'reject_reason' => $reason]);

        return $adj;
    }
}
