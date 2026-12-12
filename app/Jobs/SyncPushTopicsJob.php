<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Services\Push\TopicSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Re-checks the FCM topics of one user's devices, or of one device. */
class SyncPushTopicsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public ?int $userId = null,
        public ?int $deviceTokenId = null,
    ) {}

    public function handle(TopicSyncService $sync): void
    {
        if ($this->deviceTokenId) {
            $token = DeviceToken::find($this->deviceTokenId);
            if ($token && $token->user_id && ! $this->userId) {
                // Signed-in device: sync through the user so facts are read once.
                $sync->syncUser($token->user_id);

                return;
            }
            if ($token) {
                $sync->syncToken($token);
            }

            return;
        }

        if ($this->userId) {
            $sync->syncUser($this->userId);
        }
    }
}
