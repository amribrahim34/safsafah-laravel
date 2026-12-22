<?php

namespace App\Models;

use App\Models\Concerns\HasSeoLandingPage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\TracksSlugHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SkinConcern extends Model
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
    use TracksSlugHistory;
    use HasSeoLandingPage;

    protected $fillable = [
        'name_ar',
        'name_en',
        'target',
        'description_ar',
        'description_en',
        'slug_en',
        'slug_ar',
        'seo_title_en',
        'seo_title_ar',
        'meta_description_en',
        'meta_description_ar',
        'hero_intro_en',
        'hero_intro_ar',
        'how_it_works_en',
        'how_it_works_ar',
        'usage_tips_en',
        'usage_tips_ar',
        'pairs_well_with',
        'avoid_mixing_with',
        'featured_products',
        'routine_steps',
        'faqs_en',
        'faqs_ar',
        'is_active',
    ];

    /** Only skin values, or only hair values. A null target keeps everything. */
    public function scopeForTarget($query, ?string $target)
    {
        if (! $target || ! \App\Support\CareTarget::columnsReady()) {
            // Before the migration everything counted as skin, so a hair list is empty.
            return $target === 'hair' ? $query->whereRaw('1 = 0') : $query;
        }

        return $query->where($query->qualifyColumn('target'), $target);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_skin_concerns');
    }

    protected function slugHistoryColumns(): array
    {
        return ['slug_en' => 'en', 'slug_ar' => 'ar'];
    }
}
