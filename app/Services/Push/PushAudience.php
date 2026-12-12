<?php

namespace App\Services\Push;

use App\Jobs\SyncPushTopicsJob;

/**
 * Called whenever something that decides a user's topics changes (order, address, beauty
 * profile, sign-in on a device). Each user/device is synced once, after the response is sent,
 * so the customer never waits on Firebase and no queue worker is needed.
 */
class PushAudience
{
    /** @var array<int, true> */
    private array $users = [];

    /** @var array<int, true> */
    private array $tokens = [];

    public function userChanged(?int $userId): void
    {
        if (! $userId || isset($this->users[$userId])) {
            return;
        }
        $this->users[$userId] = true;

        SyncPushTopicsJob::dispatchAfterResponse(userId: $userId);
    }

    public function deviceChanged(int $deviceTokenId): void
    {
        if (isset($this->tokens[$deviceTokenId])) {
            return;
        }
        $this->tokens[$deviceTokenId] = true;

        SyncPushTopicsJob::dispatchAfterResponse(deviceTokenId: $deviceTokenId);
    }
}
