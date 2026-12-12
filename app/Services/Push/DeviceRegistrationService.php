<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use App\Models\User;

/**
 * The app calls this on start, after sign-in, after sign-out and when its language or FCM token
 * changes. The token is linked to whoever sent it (or to nobody when signed out); topics follow.
 */
class DeviceRegistrationService
{
    public function __construct(private readonly TopicSyncService $sync) {}

    public function register(array $data, ?User $user): DeviceToken
    {
        $device = DeviceToken::firstOrNew(['token' => $data['token']]);

        $device->fill([
            'user_id' => $user?->id,
            'platform' => $data['platform'] ?? $device->platform ?? 'android',
            'locale' => $data['locale'] ?? $device->locale ?? 'ar',
            'app_version' => $data['app_version'] ?? $device->app_version,
            'last_seen_at' => now(),
        ])->save();

        // Resolved here, not injected: PushAudience is per request, this service may outlive one.
        app(PushAudience::class)->deviceChanged($device->id);

        return $device;
    }

    public function remove(string $token): void
    {
        $device = DeviceToken::where('token', $token)->first();
        if (! $device) {
            return;
        }

        // Unsubscribe on FCM after the response; the row (and its topic rows) go now.
        $copy = $device->replicate()->setRelation('topicSubscriptions', $device->topicSubscriptions()->get());
        $device->delete();

        app()->terminating(fn () => $this->sync->unsubscribeAll($copy));
    }
}
