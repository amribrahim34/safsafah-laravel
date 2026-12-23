<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Crm\CrmOrderSync;
use Illuminate\Console\Command;

class CrmBackfill extends Command
{
    protected $signature = 'crm:backfill';

    protected $description = 'Link past orders to follow-up contacts, without creating reminders';

    public function handle(CrmOrderSync $sync): int
    {
        $linked = 0;

        Order::query()
            ->with(['user', 'address'])
            ->whereNull('crm_contact_id')
            // A deleted account asked for its data to be gone.
            ->whereDoesntHave('user', fn ($query) => $query->whereNotNull('anonymized_at'))
            ->chunkById(200, function ($orders) use ($sync, &$linked) {
                foreach ($orders as $order) {
                    $sync->link($order);
                    $linked++;
                }
            });

        $this->info("Linked {$linked} orders.");

        return self::SUCCESS;
    }
}
