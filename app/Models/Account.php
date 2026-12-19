<?php

namespace App\Models;

use App\Enums\AccountTypeEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    protected $fillable = [
        'code',
        'name_en',
        'name_ar',
        'type',
        'parent_id',
        'is_cash',
        'is_active',
    ];

    protected $casts = [
        'type'      => AccountTypeEnum::class,
        'is_cash'   => 'boolean',
        'is_active' => 'boolean',
    ];

    public function parent()
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    /** Finds a built-in account by its stable key, whatever its current name or code. */
    public static function forKey(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return $query->when($search, fn (Builder $q) => $q->where(function (Builder $w) use ($search) {
            $w->where('code', 'like', "{$search}%")
                ->orWhere('name_en', 'like', "%{$search}%")
                ->orWhere('name_ar', 'like', "%{$search}%");
        }));
    }
}
