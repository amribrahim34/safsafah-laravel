<?php

namespace App\Console\Commands;

use App\Services\StockAlertSender;
use Illuminate\Console\Command;

class SendStockAlerts extends Command
{
    protected $signature = 'stock-alerts:send';

    protected $description = 'Tell waiting shoppers about products that are available again';

    public function handle(StockAlertSender $sender): int
    {
        $this->info("Handled {$sender->sendDue()} stock alerts.");

        return self::SUCCESS;
    }
}
