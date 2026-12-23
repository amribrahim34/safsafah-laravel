<?php

namespace App\Models;

use App\Enums\CrmChannelEnum;
use Illuminate\Database\Eloquent\Model;

/** Someone the store talks to: a lead from a chat, or a customer with orders. */
class CrmContact extends Model
{
    protected $fillable = ['name', 'mobile', 'channel', 'user_id', 'last_contacted_at', 'opted_out_at'];

    protected $casts = [
        'channel' => CrmChannelEnum::class,
        'last_contacted_at' => 'datetime',
        'opted_out_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'crm_contact_id');
    }

    public function activities()
    {
        return $this->hasMany(CrmActivity::class, 'contact_id');
    }

    public function followUps()
    {
        return $this->hasMany(CrmFollowUp::class, 'contact_id');
    }
}
