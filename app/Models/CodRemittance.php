<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CodRemittance extends Model
{
    protected $fillable = [
        'provider', 'remittance_date', 'gross', 'shipping_fees', 'other_fees', 'net_received', 'deposit_account_id',
        'reference', 'notes', 'journal_entry_id', 'voided_at', 'created_by_admin_id',
    ];

    protected $casts = [
        'remittance_date' => 'date:Y-m-d',
        'gross'           => 'integer',
        'shipping_fees'   => 'integer',
        'other_fees'      => 'integer',
        'net_received'    => 'integer',
        'voided_at'       => 'datetime',
    ];

    public function orders()
    {
        return $this->hasMany(CodRemittanceOrder::class);
    }

    public function depositAccount()
    {
        return $this->belongsTo(Account::class, 'deposit_account_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
