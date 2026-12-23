<?php

namespace App\Console\Commands;

use App\Mail\CrmDailySummaryMail;
use App\Models\Admin;
use App\Services\Crm\CrmFollowUpService;
use App\Services\Mail\StoreMailer;
use Illuminate\Console\Command;

class CrmDailySummary extends Command
{
    protected $signature = 'crm:daily-summary';

    protected $description = 'Email the admins who is waiting for them today';

    public function handle(CrmFollowUpService $followUps, StoreMailer $mailer): int
    {
        $orders = $followUps->ordersToHandle();
        $reminders = $followUps->dueFollowUps();

        // A daily "nothing to do" email would soon stop being opened.
        if ($orders->isEmpty() && $reminders->isEmpty()) {
            return self::SUCCESS;
        }

        foreach (Admin::query()->pluck('email') as $email) {
            $mailer->send($email, new CrmDailySummaryMail($orders, $reminders), immediately: true);
        }

        return self::SUCCESS;
    }
}
