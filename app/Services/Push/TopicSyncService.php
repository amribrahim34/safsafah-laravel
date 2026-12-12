<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use App\Models\DeviceTokenTopic;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps each device's FCM topic subscriptions equal to PushTopics::forToken(): subscribes to
 * what's missing, unsubscribes from what no longer applies, and drops tokens FCM says are dead.
 * device_token_topics mirrors what FCM has, so a topic that failed is simply retried next time.
 */
class TopicSyncService
{
    public function __construct(
        private readonly FcmClient $fcm,
        private readonly PushTopics $topics,
    ) {}

    public function syncUser(int $userId): void
    {
        $user = User::find($userId);
        $tokens = DeviceToken::where('user_id', $userId)->get();
        if ($tokens->isEmpty()) {
            return;
        }

        $facts = $user ? $this->topics->userFacts($user) : null;
        foreach ($tokens as $token) {
            $token->setRelation('user', $user);
            $this->syncToken($token, $facts);
        }
    }

    /** @return bool false when the token turned out to be dead and was deleted */
    public function syncToken(DeviceToken $token, ?array $userFacts = null): bool
    {
        if (! $this->fcm->isConfigured()) {
            return true;
        }

        try {
            $desired = $this->topics->forToken($token, $userFacts);
            $current = $token->subscribedTopics();

            foreach (array_diff($desired, $current) as $topic) {
                $error = $this->fcm->subscribe(PushTopics::fcmName($topic), [$token->token])[$token->token] ?? null;
                if ($error === null) {
                    DeviceTokenTopic::firstOrCreate(['device_token_id' => $token->id, 'topic' => $topic]);
                } elseif (FcmClient::isDeadTokenError($error)) {
                    $token->delete();

                    return false;
                }
            }

            foreach (array_diff($current, $desired) as $topic) {
                $error = $this->fcm->unsubscribe(PushTopics::fcmName($topic), [$token->token])[$token->token] ?? null;
                if ($error === null || FcmClient::isDeadTokenError($error)) {
                    DeviceTokenTopic::where('device_token_id', $token->id)->where('topic', $topic)->delete();
                }
            }

            $token->forceFill(['topics_synced_at' => now()])->saveQuietly();
        } catch (Throwable $e) {
            Log::warning('Push topic sync failed', ['device_token_id' => $token->id, 'error' => $e->getMessage()]);
        }

        return true;
    }

    /** Unsubscribe a device from everything (before deleting it). */
    public function unsubscribeAll(DeviceToken $token): void
    {
        if (! $this->fcm->isConfigured()) {
            return;
        }

        $topics = $token->relationLoaded('topicSubscriptions')
            ? $token->topicSubscriptions->pluck('topic')->all()
            : $token->subscribedTopics();

        foreach ($topics as $topic) {
            try {
                $this->fcm->unsubscribe(PushTopics::fcmName($topic), [$token->token]);
            } catch (Throwable $e) {
                Log::warning('Push unsubscribe failed', ['device_token_id' => $token->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
