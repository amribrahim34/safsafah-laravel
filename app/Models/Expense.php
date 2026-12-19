<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = [
        'expense_date',
        'account_id',
        'paid_from_account_id',
        'amount',
        'vendor',
        'reference',
        'campaign',
        'notes',
        'attachment_path',
        'journal_entry_id',
        'voided_at',
        'created_by_admin_id',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount'       => 'integer',
        'voided_at'    => 'datetime',
    ];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function paidFrom()
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return $query->when($search, fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
            $w->where('vendor', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhere('campaign', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%");
        }));
    }
}
