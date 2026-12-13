<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminNotification extends Model
{
    public const ORDER_CREATED = 'order_created';
    public const ORDER_STATUS = 'order_status';
    public const ORDER_CANCELED = 'order_canceled';
    public const COLLABORATOR_APPLIED = 'collaborator_applied';

    protected $fillable = ['admin_id', 'type', 'title', 'body', 'link', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];
}
