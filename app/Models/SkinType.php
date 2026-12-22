<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SkinType extends Model
{
    /** Before the split migration the column does not exist yet, so the value is dropped. */
    protected static function booted(): void
    {
        static::saving(function ($model) {
            if (! \App\Support\CareTarget::columnsReady()) {
                unset($model->target);
            }
        });
    }

    use HasFactory;
    use \App\Models\Concerns\ReindexesProducts;
    protected $fillable = [
        'name_ar',
        'name_en',
        'target',
    ];

    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {
            $q->where(function ($q) use ($search) {
                $q->where('name_ar', 'like', "%{$search}%")
                  ->orWhere('name_en', 'like', "%{$search}%");
            });
        });
    }

    /** Only skin values, or only hair values. A null target keeps everything. */
    public function scopeForTarget($query, ?string $target)
    {
        if (! $target || ! \App\Support\CareTarget::columnsReady()) {
            // Before the migration everything counted as skin, so a hair list is empty.
            return $target === 'hair' ? $query->whereRaw('1 = 0') : $query;
        }

        return $query->where($query->qualifyColumn('target'), $target);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_skin_types');
    }

    public function scopeHasProducts($query)
    {
        return $query->whereHas('products');
    }
}
