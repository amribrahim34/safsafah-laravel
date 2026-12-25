<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoxItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['box_id', 'product_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
