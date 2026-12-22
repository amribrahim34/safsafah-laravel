<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\TracksSlugHistory;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use HasFactory;
    use \App\Models\Concerns\ReindexesProducts;
    use TracksSlugHistory;

    protected $fillable = [
        'name_ar',
        'name_en',
        'slug',
        'description_ar',
        'description_en',
        'meta_title_ar',
        'meta_title_en',
        'meta_description_ar',
        'meta_description_en',
        'logo',
        'is_active',
        'is_indexable',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_indexable' => 'boolean',
    ];

    // Mirror the column defaults so a freshly created model reports them before a refresh.
    protected $attributes = [
        'is_active' => true,
        'is_indexable' => true,
    ];

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Spellings that must find each other: the hamza forms of alef (and of waw and ya), ta
     * marbuta / ha, alef maqsura / ya, and the spaces and punctuation people leave out.
     */
    private const SEARCH_FOLDS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ؤ' => 'و', 'ئ' => 'ي', 'ة' => 'ه', 'ى' => 'ي',
        'ـ' => '', ' ' => '', '-' => '', '.' => '', "'" => '', '’' => '',
    ];

    /** Matches the Arabic name, the English name or the slug. */
    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {
            $term = strtr($search, self::SEARCH_FOLDS) ?: $search;

            $q->where(function ($q) use ($term) {
                foreach (['name_ar', 'name_en', 'slug'] as $column) {
                    $sql = $column;
                    $bindings = [];
                    foreach (self::SEARCH_FOLDS as $from => $to) {
                        $sql = "REPLACE({$sql}, ?, ?)";
                        array_push($bindings, (string) $from, $to);
                    }
                    $q->orWhereRaw("{$sql} LIKE ?", [...$bindings, "%{$term}%"]);
                }
            });
        });
    }

    public function getLogoUrlAttribute()
    {
        if (isset($this->logo)) {
           $img = $this->logo;
            return asset('storage/' . $img);
        }
    }

    public function scopeHasProducts($query)
    {
        return $query->whereHas('products');
    }

    /** Brands shown in the filters, the brands list and the home page. */
    public function scopeActive($query)
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    protected function slugHistoryColumns(): array
    {
        return ['slug' => null];
    }
}
