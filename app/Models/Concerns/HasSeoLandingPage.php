<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasSeoLandingPage
{
    /**
     * Initialize SEO landing page casts on the model.
     */
    public function initializeHasSeoLandingPage(): void
    {
        $this->mergeCasts([
            'pairs_well_with' => 'array',
            'avoid_mixing_with' => 'array',
            'featured_products' => 'array',
            'routine_steps' => 'array',
            'faqs_en' => 'array',
            'faqs_ar' => 'array',
            'is_active' => 'boolean',
        ]);
    }

    /**
     * Filter records by Arabic or English name or slug.
     */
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

    /**
     * Filter records that have at least one attached product.
     */
    public function scopeHasProducts(Builder $query): Builder
    {
        return $query->whereHas('products');
    }

    /**
     * Filter active landing page records.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    /**
     * Filter indexable landing page records (active with at least 3 attached products).
     */
    public function scopeIndexable(Builder $query): Builder
    {
        return $query
            ->where($this->qualifyColumn('is_active'), true)
            ->has('products', '>=', 3);
    }

    /**
     * Match either English or Arabic slug.
     */
    public function scopeBySlug(Builder $query, string $slug): Builder
    {
        return $query->where(function (Builder $q) use ($slug): void {
            $q->where($this->qualifyColumn('slug_en'), $slug)
                ->orWhere($this->qualifyColumn('slug_ar'), $slug);
        });
    }

    /**
     * Determine whether localized editorial hero intro content is present.
     */
    public function hasEditorialContent(): bool
    {
        return filled($this->hero_intro_en) || filled($this->hero_intro_ar);
    }

    /**
     * Determine whether the landing page should be indexed by search engines.
     */
    public function getIsIndexableAttribute(): bool
    {
        if (! ($this->is_active ?? true)) {
            return false;
        }

        $productsCount = array_key_exists('products_count', $this->attributes)
            ? (int) $this->attributes['products_count']
            : $this->products()->count();

        if ($productsCount < 3) {
            return false;
        }

        return $this->hasEditorialContent();
    }
}
