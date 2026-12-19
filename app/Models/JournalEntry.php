<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Posted entries are immutable: update and delete are refused so the ledger can only be
 * corrected with a reversing entry.
 */
class JournalEntry extends Model
{
    protected $fillable = [
        'number',
        'entry_date',
        'memo',
        'kind',
        'source_type',
        'source_id',
        'event',
        'reverses_entry_id',
        'created_by_admin_id',
    ];

    protected $casts = [
        'entry_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Posted journal entries cannot be changed. Reverse the entry instead.'));
        static::deleting(fn () => throw new \LogicException('Posted journal entries cannot be deleted. Reverse the entry instead.'));
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function reverses()
    {
        return $this->belongsTo(JournalEntry::class, 'reverses_entry_id');
    }

    public function reversal()
    {
        return $this->hasOne(JournalEntry::class, 'reverses_entry_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function getReferenceAttribute(): string
    {
        return 'JE-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }
}
