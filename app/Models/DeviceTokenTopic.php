<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A topic a device token is subscribed to on FCM right now (topic key without the env prefix). */
class DeviceTokenTopic extends Model
{
    protected $fillable = ['device_token_id', 'topic'];

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(DeviceToken::class);
    }
}
