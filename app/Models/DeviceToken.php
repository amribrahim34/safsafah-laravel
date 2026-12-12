<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One app install that can receive push notifications (an FCM registration token).
 * Linked to a user while that user is signed in on the device; null for guests.
 */
class DeviceToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'platform',
        'locale',
        'app_version',
        'last_seen_at',
        'topics_synced_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'topics_synced_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topicSubscriptions(): HasMany
    {
        return $this->hasMany(DeviceTokenTopic::class);
    }

    /** @return list<string> */
    public function subscribedTopics(): array
    {
        return $this->topicSubscriptions()->pluck('topic')->all();
    }
}
