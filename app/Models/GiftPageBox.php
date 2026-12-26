<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftPageBox extends Model
{
    public $timestamps = false;

    protected $fillable = ['gift_page_id', 'box_id', 'line', 'sort_order', 'is_visible'];

    protected $casts = ['sort_order' => 'integer', 'is_visible' => 'boolean'];

    public function box()
    {
        return $this->belongsTo(Box::class);
    }
}
