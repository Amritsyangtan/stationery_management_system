<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\User;
use App\Services\Accounting\LedgerService;
use App\Support\Authz;
use Illuminate\Support\Facades\DB;

/**
 * खर्च: Accountant ले entry (pending) → Manager ले approve (journal post)।
 * Approved खर्च cancel गर्दा reversal entry।
 */
class ExpenseService
{
    public function __construct(private LedgerService $ledger)
    {
    }

    public function approve(Expense $expense, User $user): Expense
    {
        Authz::require($user, 'expense.approve', 'खर्च स्वीकृत गर्ने अनुमति छैन।');
        Authz::requireDifferentApprover($user, $expense->created_by);

        return DB::transaction(function () use ($expense, $user) {
            $e = Expense::query()->with('category')->lockForUpdate()->findOrFail($expense->id);
            if ($e->status !== 'pending') {
                throw new BusinessException('यो खर्च पहिले नै निर्णय भइसकेको छ।');
            }
            $acc = Account::forMethod($e->method);
            $this->ledger->post($e->expense_date, $e, "खर्च {$e->expense_no} — {$e->category?->name}", [
                ['account' => Account::EXPENSE, 'debit' => $e->amount],
                ['account' => $acc->code, 'credit' => $e->amount],
            ]);
            $e->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'account_id' => $acc->id]);

            return $e;
        });
    }

    public function reject(Expense $expense, string $reason, User $user): Expense
    {
        Authz::require($user, 'expense.approve');
        if ($expense->status !== 'pending') {
            throw new BusinessException('यो खर्च पहिले नै निर्णय भइसकेको छ।');
        }
        $expense->update(['status' => 'rejected', 'approved_by' => $user->id, 'approved_at' => now(), 'status_reason' => $reason]);

        return $expense;
    }

    public function cancel(Expense $expense, string $reason, User $user): Expense
    {
        Authz::require($user, 'expense.approve', 'खर्च cancel गर्ने अनुमति छैन।');
        if (blank($reason)) {
            throw new BusinessException('कारण लेख्नुहोस्।');
        }

        return DB::transaction(function () use ($expense, $reason) {
            $e = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            if ($e->status !== 'approved') {
                throw new BusinessException('स्वीकृत खर्च मात्र cancel हुन्छ।');
            }
            $this->ledger->reverseFor($e, now()->toDateString(), "खर्च cancel {$e->expense_no}");
            $e->update(['status' => 'cancelled', 'status_reason' => $reason]);
            $e->logAction('cancelled', $reason);

            return $e;
        });
    }
}
