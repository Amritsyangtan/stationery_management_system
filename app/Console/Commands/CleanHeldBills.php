<?php

namespace App\Console\Commands;

use App\Models\HeldBill;
use Illuminate\Console\Command;

class CleanHeldBills extends Command
{
    protected $signature = 'shop:clean-held-bills {--hours=24}';

    protected $description = 'पुराना Hold बिल हटाउने (stock मा असर छैन)';

    public function handle(): int
    {
        $n = HeldBill::query()->where('updated_at', '<', now()->subHours((int) $this->option('hours')))->delete();
        $this->info("{$n} वटा hold बिल हटाइयो।");

        return self::SUCCESS;
    }
}
