<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CodRemittanceOrder extends Model
{
    protected $fillable = ['cod_remittance_id', 'order_id', 'amount'];

    protected $casts = ['amount' => 'integer'];

    public function remittance()
    {
        return $this->belongsTo(CodRemittance::class, 'cod_remittance_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
