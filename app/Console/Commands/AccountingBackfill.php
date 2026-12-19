<?php

namespace App\Console\Commands;

use App\Services\Admin\Accounting\SalesBackfillService;
use Illuminate\Console\Command;

class AccountingBackfill extends Command
{
    protected $signature = 'accounting:backfill {--from= : First day to post, YYYY-MM-DD} {--dry-run : Only count what would be posted}';

    protected $description = 'Post past orders, courier fees, commissions and payouts to the books, and start automatic posting from that day';

    public function handle(SalesBackfillService $backfill): int
    {
        $from = $this->option('from');

        if (! $from || ! strtotime($from)) {
            $this->error('Give a start day, for example --from=2026-12-01');

            return self::FAILURE;
        }

        $result = $backfill->run($from, (bool) $this->option('dry-run'));

        $this->table(['What', 'Count'], collect($result)->except(['from', 'dry_run'])->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->info($result['dry_run'] ? 'Dry run: nothing was posted.' : 'Done. Automatic posting now starts from '.$result['from'].'.');

        return self::SUCCESS;
    }
}
