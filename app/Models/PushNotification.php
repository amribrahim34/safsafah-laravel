<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Log of a push notification sent from the admin panel. */
class PushNotification extends Model
{
    public const TARGET_TOPIC = 'topic';

    public const TARGET_CONDITION = 'condition';

    public const TARGET_USER = 'user';

    public const STATUS_SENT = 'sent';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'admin_id',
        'title',
        'body',
        'image_url',
        'link',
        'target_type',
        'topic',
        'topics',
        'condition',
        'user_id',
        'audience_estimate',
        'status',
        'success_count',
        'failure_count',
        'fcm_message_id',
        'error',
        'sent_at',
    ];

    protected $casts = [
        'topics' => 'array',
        'sent_at' => 'datetime',
        'audience_estimate' => 'integer',
        'success_count' => 'integer',
        'failure_count' => 'integer',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
