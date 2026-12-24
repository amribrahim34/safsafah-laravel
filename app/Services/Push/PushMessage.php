<?php

namespace App\Services\Push;

/** The FCM message body shared by admin and automatic pushes. */
final class PushMessage
{
    public static function build(string $title, string $body, ?string $imageUrl = null, ?string $link = null): array
    {
        $notification = ['title' => $title, 'body' => $body];
        $androidNotification = ['channel_id' => PushSender::ANDROID_CHANNEL, 'sound' => 'default'];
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
}
