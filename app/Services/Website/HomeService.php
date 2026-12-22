<?php

namespace App\Services\Website;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;

class HomeService
{
    /**
     * Create a new class instance.
     */
    public function getHomeData()
    {
        return [
            'sliders' => [], 
            'categories' => $this->getCategories(),
            'brands' => $this->getBrands(),
            'featuredProducts' => $this->getBestSellers(),
            'newArrivals' => $this->getNewArrivals(),
        ];
    }

    public function getNewArrivals()
    {
        return Product::with(ProductService::catalogRelations())->inStockFirst()->latest()->take(4)->get();
    }

    public function getCategories()
    {
        $categories = Category::take(9)->get();
        CategoryService::attachSubtreeCounts($categories);

        return $categories;
    }

    public function getBrands()
    {
        return Brand::active()
        ->whereHas('products')
        ->withCount('products')
        ->orderBy('products_count', 'desc')
        ->take(8)->get();
    }

    public function getBestSellers()
    {
        // For now, returning featured products as best sellers
        return Product::with(ProductService::catalogRelations())->inStockFirst()->orderBy('products.id')->take(4)->get();
    }
}
