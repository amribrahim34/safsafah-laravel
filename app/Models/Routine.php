<?php

namespace App\Models;

use App\Models\Concerns\TracksSlugHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named set of products with step-by-step usage (when, how often, how much), for given
 * skin or hair types and concerns.
 */
class Routine extends Model
{
    use TracksSlugHistory;

    /** A routine needs at least this many steps to be indexed by search engines. */
    public const MIN_INDEXABLE_STEPS = 2;

    protected $fillable = [
        'name_en',
        'name_ar',
        'slug_en',
        'slug_ar',
        'target',
        'seo_title_en',
        'seo_title_ar',
        'meta_description_en',
        'meta_description_ar',
        'hero_intro_en',
        'hero_intro_ar',
        'expected_results_en',
        'expected_results_ar',
        'dos_en',
        'dos_ar',
        'donts_en',
        'donts_ar',
        'faqs_en',
        'faqs_ar',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'dos_en' => 'array',
        'dos_ar' => 'array',
        'donts_en' => 'array',
        'donts_ar' => 'array',
        'faqs_en' => 'array',
        'faqs_ar' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function steps(): HasMany
    {
        return $this->hasMany(RoutineStep::class)->orderBy('position');
    }

    public function skinTypes(): BelongsToMany
    {
        return $this->belongsToMany(SkinType::class, 'routine_skin_types');
    }

    public function skinConcerns(): BelongsToMany
    {
        return $this->belongsToMany(SkinConcern::class, 'routine_skin_concerns');
    }

    protected function slugHistoryColumns(): array
    {
        return ['slug_en' => 'en', 'slug_ar' => 'ar'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    public function scopeForTarget(Builder $query, ?string $target): Builder
    {
        return $target ? $query->where($this->qualifyColumn('target'), $target) : $query;
    }

    /** Match either the English or the Arabic slug. */
    public function scopeBySlug(Builder $query, string $slug): Builder
    {
        return $query->where(function (Builder $q) use ($slug): void {
            $q->where($this->qualifyColumn('slug_en'), $slug)
                ->orWhere($this->qualifyColumn('slug_ar'), $slug);
        });
    }

    /** Filter by Arabic or English name or slug. */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return $query->when($search, function (Builder $q) use ($search): void {
            $q->where(function (Builder $q) use ($search): void {
                $q->where($this->qualifyColumn('name_ar'), 'like', "%{$search}%")
                    ->orWhere($this->qualifyColumn('name_en'), 'like', "%{$search}%")
                    ->orWhere($this->qualifyColumn('slug_ar'), 'like', "%{$search}%")
                    ->orWhere($this->qualifyColumn('slug_en'), 'like', "%{$search}%");
            });
        });
    }

    /** Active, with at least two steps and an intro text in one language. */
    public function getIsIndexableAttribute(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $stepsCount = array_key_exists('steps_count', $this->attributes)
            ? (int) $this->attributes['steps_count']
            : $this->steps()->count();

        if ($stepsCount < self::MIN_INDEXABLE_STEPS) {
            return false;
        }

        return filled($this->hero_intro_en) || filled($this->hero_intro_ar);
    }

    /**
     * The price of the whole routine: each product once, even when it is used morning and evening.
     * Needs the steps and their products loaded.
     */
    public function totalPrice(): float
    {
        return (float) $this->steps
            ->filter(fn (RoutineStep $step) => $step->product !== null)
            ->unique('product_id')
            ->sum(fn (RoutineStep $step) => $step->product->final_price);
    }
}
