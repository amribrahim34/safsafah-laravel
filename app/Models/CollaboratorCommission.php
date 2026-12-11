<?php

namespace App\Models;

use App\Enums\CollaboratorCommissionStatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CollaboratorCommission extends Model
{
    use HasFactory;

    protected $fillable = [
        'collaborator_id',
        'order_id',
        'promo_code_id',
        'commission_base',
        'commission_rate',
        'amount',
        'status',
        'approved_at',
        'payout_id',
    ];

    protected $attributes = [
        'status' => CollaboratorCommissionStatusEnum::PENDING->value,
    ];

    protected $casts = [
        'commission_base' => 'float',
        'commission_rate' => 'float',
        'amount'          => 'float',
        'approved_at'     => 'datetime',
    ];

    public function collaborator()
    {
        return $this->belongsTo(Collaborator::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function payout()
    {
        return $this->belongsTo(CollaboratorPayout::class, 'payout_id');
    }

    public function scopeStatus($query, $status)
    {
        return $query->when($status, fn ($q) => $q->where('status', $status));
    }
}
