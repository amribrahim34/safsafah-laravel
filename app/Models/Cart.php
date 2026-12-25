<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Cart extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'promo_code_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, CartItem::class)
        ->withPivot('quantity');
    }

    public function boxes()
    {
        return $this->hasMany(CartBox::class)->orderBy('id');
    }

    public function promoCode()
    {
        return $this->belongsTo(PromoCode::class);
    }
}
