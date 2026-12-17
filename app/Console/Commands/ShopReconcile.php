<?php

namespace App\Console\Commands;

use App\Services\Inventory\StockService;
use App\Services\Party\PartyLedgerService;
use App\Support\Notifier;
use Illuminate\Console\Command;

/** हरेक रात: stock cache र ग्राहक बाँकी ledger सँग मिल्छ कि जाँच्ने */
class ShopReconcile extends Command
{
    protected $signature = 'shop:reconcile {--fix : Stock cache लाई ledger अनुसार मिलाउने}';

    protected $description = 'Stock र ग्राहक खाता मिलान जाँच';

    public function handle(StockService $stock, PartyLedgerService $parties): int
    {
        $issues = array_merge($stock->reconcile((bool) $this->option('fix')), $parties->customerMismatches());
        if ($issues === []) {
            $this->info('सबै मिलेको छ ✔');

            return self::SUCCESS;
        }
        foreach ($issues as $i) {
            $this->warn($i);
        }
        Notifier::toPermission('notifications.receive', 'हिसाब मिलान फरक भेटियो', implode("\n", array_slice($issues, 0, 10)), 'danger');

        return self::FAILURE;
    }
}
