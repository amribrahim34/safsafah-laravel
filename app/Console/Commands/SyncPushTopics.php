<?php

namespace App\Console\Commands;

use App\Models\DeviceToken;
use App\Services\Push\TopicSyncService;
use Illuminate\Console\Command;

/**
 * Re-checks every device's FCM topics. Run it once after adding FIREBASE_CREDENTIALS (devices
 * that registered before that have no topics yet) and whenever the topic rules change.
 */
class SyncPushTopics extends Command
{
    protected $signature = 'push:sync-topics {--user= : Only this user id}';

    protected $description = 'Subscribe/unsubscribe every app device to the push topics it belongs in';

    public function handle(TopicSyncService $sync): int
    {
        if ($userId = $this->option('user')) {
            $sync->syncUser((int) $userId);
            $this->info('Synced user '.$userId);

            return self::SUCCESS;
        }

        $users = 0;
        DeviceToken::query()->whereNotNull('user_id')->distinct()->orderBy('user_id')
            ->pluck('user_id')
            ->each(function ($id) use ($sync, &$users) {
                $sync->syncUser((int) $id);
                $users++;
            });

        $guests = 0;
        DeviceToken::query()->whereNull('user_id')->orderBy('id')->chunkById(200, function ($tokens) use ($sync, &$guests) {
            foreach ($tokens as $token) {
                $sync->syncToken($token);
                $guests++;
            }
        });

        $this->info("Synced devices of {$users} users and {$guests} guest devices.");

        return self::SUCCESS;
    }
}
