<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Purchase extends Model
{
    protected $fillable = [
        'supplier_id',
        'purchase_date',
        'invoice_number',
        'total',
        'paid_from_account_id',
        'notes',
        'attachment_path',
        'journal_entry_id',
        'voided_at',
        'created_by_admin_id',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'total'         => 'integer',
        'voided_at'     => 'datetime',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines()
    {
        return $this->hasMany(PurchaseLine::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function paidFrom()
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function journalEntry()
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** Piastres paid so far: in full at purchase time, or the sum of payments not voided. */
    public function paidAmount(): int
    {
        if ($this->paid_from_account_id) {
            return $this->total;
        }

        $payments = $this->relationLoaded('payments') ? $this->payments : $this->payments()->get();

        return (int) $payments->whereNull('voided_at')->sum('amount');
    }

    public function outstanding(): int
    {
        return $this->voided_at ? 0 : max($this->total - $this->paidAmount(), 0);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return $query->when($search, fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
            $w->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                ->orWhereHas('lines', fn ($l) => $l->where('product_name', 'like', "%{$search}%"));
        }));
    }
}
