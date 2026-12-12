<?php

namespace App\Services\Push;

use App\Models\Admin;
use App\Models\DeviceToken;
use App\Models\PushNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends an admin notification to a topic, a combination of topics (FCM condition) or one
 * customer's devices, and logs it in push_notifications.
 */
class PushSender
{
    /** Android shows these under one channel the app creates; keep in sync with the app. */
    public const ANDROID_CHANNEL = 'safsafah_offers';

    public function __construct(private readonly FcmClient $fcm) {}

    public function send(array $data, ?Admin $admin, ?UploadedFile $image = null): PushNotification
    {
        if (! $this->fcm->isConfigured()) {
            throw ValidationException::withMessages([
                'target' => 'الإشعارات مش متظبطة على السيرفر لسه (FIREBASE_CREDENTIALS).',
            ]);
        }

        $imageUrl = $image ? $this->storeImage($image) : ($data['image_url'] ?? null);
        $message = $this->message($data['title'], $data['body'], $imageUrl, $data['link'] ?? null);

        $log = new PushNotification([
            'admin_id' => $admin?->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'image_url' => $imageUrl,
            'link' => $data['link'] ?? null,
            'status' => PushNotification::STATUS_FAILED,
        ]);

        $target = $data['target'];
        if ($target === 'user') {
            return $this->sendToUser((int) $data['user_id'], $message, $log);
        }

        if ($target === 'topic') {
            $log->fill([
                'target_type' => PushNotification::TARGET_TOPIC,
                'topic' => $data['topic'],
                'topics' => [$data['topic']],
            ]);
            $fcmTarget = ['topic' => PushTopics::fcmName($data['topic'])];
        } else {
            $condition = self::condition($data['topics'], $data['match'] ?? 'all', $data['exclude_topics'] ?? []);
            $log->fill([
                'target_type' => PushNotification::TARGET_CONDITION,
                'topics' => ['include' => array_values($data['topics']), 'match' => $data['match'] ?? 'all', 'exclude' => array_values($data['exclude_topics'] ?? [])],
                'condition' => $condition,
            ]);
            $fcmTarget = ['condition' => $condition];
        }

        $log->audience_estimate = $this->estimate($data);

        try {
            $result = $this->fcm->send($fcmTarget, $message);
        } catch (Throwable $e) {
            $result = ['ok' => false, 'message_id' => null, 'error' => $e->getMessage()];
        }

        $log->fill([
            'status' => $result['ok'] ? PushNotification::STATUS_SENT : PushNotification::STATUS_FAILED,
            'success_count' => $result['ok'] ? 1 : 0,
            'failure_count' => $result['ok'] ? 0 : 1,
            'fcm_message_id' => $result['message_id'],
            'error' => $result['error'],
            'sent_at' => $result['ok'] ? now() : null,
        ])->save();

        return $log;
    }

    /**
     * How many registered devices match, from our own subscription records. FCM itself
     * doesn't report topic sizes, so this is our best count.
     */
    public function estimate(array $data): int
    {
        if (($data['target'] ?? null) === 'user') {
            return DeviceToken::where('user_id', $data['user_id'] ?? 0)->count();
        }

        $query = DeviceToken::query();
        if (($data['target'] ?? null) === 'topic') {
            return $this->withTopic($query, $data['topic'])->count();
        }

        $include = array_values($data['topics'] ?? []);
        if (($data['match'] ?? 'all') === 'any') {
            $query->whereHas('topicSubscriptions', fn (Builder $q) => $q->whereIn('topic', $include));
        } else {
            foreach ($include as $topic) {
                $this->withTopic($query, $topic);
            }
        }
        foreach ($data['exclude_topics'] ?? [] as $topic) {
            $query->whereDoesntHave('topicSubscriptions', fn (Builder $q) => $q->where('topic', $topic));
        }

        return $query->count();
    }

    /** FCM condition, e.g. 'buyers' in topics && 'region_cairo' in topics && !('lang_en' in topics). */
    public static function condition(array $topics, string $match, array $exclude = []): string
    {
        $in = fn (string $t) => "'".PushTopics::fcmName($t)."' in topics";
        $include = array_map($in, array_values($topics));
        $joined = implode($match === 'any' ? ' || ' : ' && ', $include);
        if (count($include) > 1 && $match === 'any' && $exclude) {
            $joined = '('.$joined.')';
        }

        $parts = [$joined];
        foreach ($exclude as $topic) {
            $parts[] = '!('.$in($topic).')';
        }

        return implode(' && ', $parts);
    }

    private function sendToUser(int $userId, array $message, PushNotification $log): PushNotification
    {
        $tokens = DeviceToken::where('user_id', $userId)->get();
        $log->fill([
            'target_type' => PushNotification::TARGET_USER,
            'user_id' => $userId,
            'audience_estimate' => $tokens->count(),
        ]);

        if ($tokens->isEmpty()) {
            throw ValidationException::withMessages([
                'user_id' => 'العميل ده مفيش عنده التطبيق مسجّل للإشعارات.',
            ]);
        }

        $ok = 0;
        $failed = 0;
        $errors = [];
        $messageId = null;
        foreach ($tokens as $token) {
            try {
                $result = $this->fcm->send(['token' => $token->token], $message);
            } catch (Throwable $e) {
                $result = ['ok' => false, 'message_id' => null, 'error' => $e->getMessage(), 'unregistered' => false];
            }

            if ($result['ok']) {
                $ok++;
                $messageId ??= $result['message_id'];
            } else {
                $failed++;
                $errors[] = $result['error'];
                if ($result['unregistered'] ?? false) {
                    $token->delete();
                }
            }
        }

        $log->fill([
            'status' => $ok === 0 ? PushNotification::STATUS_FAILED : ($failed ? PushNotification::STATUS_PARTIAL : PushNotification::STATUS_SENT),
            'success_count' => $ok,
            'failure_count' => $failed,
            'fcm_message_id' => $messageId,
            'error' => $errors ? Str::limit(implode(' | ', array_unique($errors)), 1000) : null,
            'sent_at' => $ok ? now() : null,
        ])->save();

        return $log;
    }

    private function withTopic(Builder $query, string $topic): Builder
    {
        return $query->whereHas('topicSubscriptions', fn (Builder $q) => $q->where('topic', $topic));
    }

    private function message(string $title, string $body, ?string $imageUrl, ?string $link): array
    {
        $notification = ['title' => $title, 'body' => $body];
        $androidNotification = ['channel_id' => self::ANDROID_CHANNEL, 'sound' => 'default'];
        if ($imageUrl) {
            $notification['image'] = $imageUrl;
        }

        $message = [
            'notification' => $notification,
            // Data values must be strings. The app opens "link" when the notification is tapped.
            'data' => array_filter(['link' => (string) $link], fn ($v) => $v !== ''),
            'android' => ['priority' => 'HIGH', 'notification' => $androidNotification],
            'apns' => ['payload' => ['aps' => ['sound' => 'default', 'mutable-content' => 1]]],
        ];
        if ($imageUrl) {
            $message['apns']['fcm_options'] = ['image' => $imageUrl];
        }
        if ($message['data'] === []) {
            unset($message['data']);
        }

        return $message;
    }

    private function storeImage(UploadedFile $image): string
    {
        $extension = strtolower($image->guessExtension() ?: $image->getClientOriginalExtension() ?: 'jpg');
        $path = Storage::disk('public')->putFileAs('push', $image, 'push-'.Str::uuid().'.'.($extension === 'jpeg' ? 'jpg' : $extension));

        return asset('storage/'.$path);
    }
}
