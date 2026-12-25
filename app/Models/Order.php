<?php

namespace App\Models;

use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ObservedBy(OrderObserver::class)]
class Order extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'total',
        'subtotal',
        'tax',
        'shipping',
        'discount',
        'points_redeemed',
        'points_discount',
        'status',
        'promo_code_id',
        'address_id',
        'recipient_phone',
        'crm_contact_id',
    ];

    public function crmContact()
    {
        return $this->belongsTo(CrmContact::class, 'crm_contact_id');
    }

    public function crmActivities()
    {
        return $this->hasMany(CrmActivity::class);
    }

    public function crmFollowUps()
    {
        return $this->hasMany(CrmFollowUp::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function boxes()
    {
        return $this->hasMany(OrderBox::class)->orderBy('id');
    }

    /** What to eager load for an order's gift slips; nothing before the migration has run. */
    public static function boxRelations(): array
    {
        return \App\Support\GiftBoxes::ready() ? ['boxes.box'] : [];
    }

    public function shipment()
    {
        return $this->hasOne(Shipment::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function address()
    {
        return $this->belongsTo(Address::class);
    }

    public function collaboratorCommission()
    {
        return $this->hasOne(CollaboratorCommission::class);
    }

    public function promoCodes()
    {
        return $this->belongsToMany(PromoCode::class, 'order_promo_codes')
            ->withPivot('discount_amount')
            ->withTimestamps();
    }

    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {
             $q->where('id', 'like', "%{$search}%")
               ->orWhereHas('user', function($q) use ($search){
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('mobile', 'like', "%{$search}%");
               });
        });
    }
}
