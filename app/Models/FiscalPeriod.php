<?php

namespace App\Models;

use App\Enums\PeriodStatusEnum;
use Illuminate\Database\Eloquent\Model;

class FiscalPeriod extends Model
{
    protected $fillable = [
        'year',
        'month',
        'status',
        'closed_at',
        'closed_by_admin_id',
        'snapshot',
        'history',
    ];

    protected $casts = [
        'status'    => PeriodStatusEnum::class,
        'closed_at' => 'datetime',
        'snapshot'  => 'array',
        'history'   => 'array',
    ];

    public function closedBy()
    {
        return $this->belongsTo(Admin::class, 'closed_by_admin_id');
    }
}
