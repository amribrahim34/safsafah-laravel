<?php

namespace App\Models;

use App\Enums\CrmOutcomeEnum;
use Illuminate\Database\Eloquent\Model;

class CrmActivity extends Model
{
    public const NOTE = 'note';
    public const CONTACT = 'contact';

    protected $fillable = ['contact_id', 'order_id', 'type', 'outcome', 'body', 'promo_code_id', 'admin_id'];

    protected $casts = ['outcome' => CrmOutcomeEnum::class];

    public function contact()
    {
        return $this->belongsTo(CrmContact::class, 'contact_id');
    }
}
