<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessException;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionLine;
use App\Services\Numbering\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * हल्का double-entry journal। प्रयोगकर्ताले debit/credit देख्नु पर्दैन — Service हरूले आफैं post गर्छन्।
 * Delete कहिल्यै हुँदैन; गल्ती भए reversal entry।
 */
class LedgerService
{
    public function __construct(private DocumentNumberService $numbers)
    {
    }

    /**
     * @param  array<int, array{account:string, debit?:mixed, credit?:mixed, party?:?Model}>  $lines
     */
    public function post($date, ?Model $source, string $narration, array $lines): ?Transaction
    {
        $clean = [];
        $dr = '0';
        $cr = '0';
        foreach ($lines as $l) {
            $d = Money::round($l['debit'] ?? 0);
            $c = Money::round($l['credit'] ?? 0);
            if (Money::cmp($d, 0) < 0) {
                [$d, $c] = [Money::zero(), Money::round(Money::sub($c, $d))];
            }
            if (Money::cmp($c, 0) < 0) {
                [$d, $c] = [Money::round(Money::sub($d, $c)), Money::zero()];
            }
            if (Money::isZero($d) && Money::isZero($c)) {
                continue;
            }
            $clean[] = ['account' => $l['account'], 'debit' => $d, 'credit' => $c, 'party' => $l['party'] ?? null];
            $dr = Money::add($dr, $d);
            $cr = Money::add($cr, $c);
        }

        if ($clean === []) {
            return null;
        }
        if (Money::cmp($dr, $cr) !== 0) {
            throw new BusinessException("Journal मिलेन (Debit {$dr} ≠ Credit {$cr}) — {$narration}");
        }

        return DB::transaction(function () use ($date, $source, $narration, $clean) {
            $txn = Transaction::query()->create([
                'voucher_no' => $this->numbers->next('journal', $date),
                'transaction_date' => $date,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'narration' => mb_substr($narration, 0, 250),
                'created_by' => auth()->id(),
            ]);
            $accounts = Account::query()->whereIn('code', array_column($clean, 'account'))->pluck('id', 'code');
            foreach ($clean as $l) {
                if (! isset($accounts[$l['account']])) {
                    throw new BusinessException("Account {$l['account']} भेटिएन। Seeder चलाउनुहोस्।");
                }
                TransactionLine::query()->create([
                    'transaction_id' => $txn->id,
                    'account_id' => $accounts[$l['account']],
                    'debit' => $l['debit'],
                    'credit' => $l['credit'],
                    'party_type' => $l['party']?->getMorphClass(),
                    'party_id' => $l['party']?->getKey(),
                ]);
            }

            return $txn;
        });
    }

    /** एउटा source का सबै (reverse नभएका) journal उल्टाउने */
    public function reverseFor(Model $source, $date, string $narration): void
    {
        $txns = Transaction::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->whereNull('reversed_by_id')
            ->whereNull('reversal_of_id')
            ->with('lines.account')
            ->get();

        foreach ($txns as $t) {
            $lines = $t->lines->map(fn ($l) => [
                'account' => $l->account->code,
                'debit' => $l->credit,
                'credit' => $l->debit,
                'party' => $l->party_type ? $l->party : null,
            ])->all();
            $rev = $this->post($date, $source, "उल्टो: {$narration} ({$t->voucher_no})", $lines);
            if ($rev) {
                $rev->update(['reversal_of_id' => $t->id]);
                $t->update(['reversed_by_id' => $rev->id]);
            }
        }
    }

    /** Account को balance (debit − credit), मिति सीमासहित */
    public function balance(string $code, $from = null, $to = null): string
    {
        $row = TransactionLine::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_lines.transaction_id')
            ->join('accounts', 'accounts.id', '=', 'transaction_lines.account_id')
            ->where('accounts.code', $code)
            ->when($from, fn ($q) => $q->whereDate('transactions.transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transactions.transaction_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(transaction_lines.debit),0) d, COALESCE(SUM(transaction_lines.credit),0) c')
            ->first();

        return Money::round(Money::sub($row->d ?? 0, $row->c ?? 0));
    }
}
