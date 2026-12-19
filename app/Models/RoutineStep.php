<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoutineStep extends Model
{
    public const PERIODS = ['am', 'pm', 'both'];

    public const FREQUENCIES = ['daily', 'every_other_day', 'times_per_week', 'weekly', 'as_needed'];

    protected $fillable = [
        'routine_id',
        'product_id',
        'position',
        'step_label_en',
        'step_label_ar',
        'period',
        'frequency',
        'times_per_week',
        'amount_en',
        'amount_ar',
        'instructions_en',
        'instructions_ar',
        'wait_minutes',
        'warning_en',
        'warning_ar',
        'is_optional',
    ];

    protected $casts = [
        'position' => 'integer',
        'times_per_week' => 'integer',
        'wait_minutes' => 'integer',
        'is_optional' => 'boolean',
    ];

    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
