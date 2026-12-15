<?php

namespace App\Services\Website;
use App\Models\Brand;
use App\Models\Category;
use App\Models\SkinType;
use App\Models\SkinConcern;
use App\Models\ActiveIngredient;
use App\Support\CareTarget;

class FilterService
{
    public function getCategories()
    {
        $categories = Category::with('children')
            ->hasProducts()
            ->get();

        CategoryService::attachSubtreeCounts(
            $categories->concat($categories->pluck('children')->flatten())
        );

        return $categories;
    }

    public function getBrands()
    {
        return Brand::query()
            ->active()
            ->withCount('products')
            ->hasProducts()
            ->get();
    }

    public function getSkinTypes(?string $target = null)
    {
        $skinTypes = SkinType::select(array_merge(['id', 'name_ar', 'name_en'], CareTarget::columnsReady() ? ['target'] : []))
        ->forTarget($target)
        ->hasProducts()
        ->get();
        return $skinTypes;
    }   

    public function getSkinConcerns(?string $target = null)
    {
        return SkinConcern::select([
            ...(CareTarget::columnsReady() ? ['target'] : []),
            'id',
            'name_ar',
            'name_en',
            'slug_ar',
            'slug_en',
            'hero_intro_ar',
            'hero_intro_en',
            'is_active',
        ])
            ->forTarget($target)
            ->withCount('products')
            ->hasProducts()
            ->get();
    }

    public function getActiveIngredients()
    {
        return ActiveIngredient::select([
            'id',
            'name_ar',
            'name_en',
            'slug_ar',
            'slug_en',
            'hero_intro_ar',
            'hero_intro_en',
            'is_active',
        ])
            ->withCount('products')
            ->hasProducts()
            ->get();
    }
}
