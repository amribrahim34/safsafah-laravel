<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierPayment extends Model
{
    protected $fillable = [
        'purchase_id',
        'amount',
        'paid_from_account_id',
        'payment_date',
        'reference',
        'journal_entry_id',
        'voided_at',
        'created_by_admin_id',
    ];

    protected $casts = [
        'amount'       => 'integer',
        'payment_date' => 'date',
        'voided_at'    => 'datetime',
    ];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function paidFrom()
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
