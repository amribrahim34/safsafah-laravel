<?php

namespace App\Services\Admin;

use App\Models\Brand;
use App\Services\FileUploadService;
use Illuminate\Support\Facades\Storage;

class BrandService
{
    public function __construct(private FileUploadService $fileUploadService)
    {
    }

    /** @param  string|null  $sort  products_desc or products_asc; the order they were added otherwise */
    public function getAllBrandsPagenated(
        $search = null,
        bool $withoutProducts = false,
        ?string $sort = null,
        bool $withoutSuppliers = false,
    ) {
        return Brand::query()
            ->withCount([
                'products',
                // A product counts once however many suppliers quote it.
                'products as products_with_suppliers_count' => fn ($q) => $q->whereHas('supplierPrices'),
            ])
            ->search($search)
            ->when($withoutProducts, fn ($q) => $q->doesntHave('products'))
            // Brands that do have products, none of which any supplier quotes.
            ->when($withoutSuppliers, fn ($q) => $q
                ->has('products')
                ->whereDoesntHave('products', fn ($p) => $p->whereHas('supplierPrices')))
            ->when($sort, fn ($q) => $q
                ->orderBy('products_count', $sort === 'products_asc' ? 'asc' : 'desc')
                ->orderBy('name_en'))
            ->orderBy('id')
            ->paginate(10);
    }

    public function getAllBrandsForSelect()
    {
        return Brand::all();
    }

    public function createBrand($data)
    {
        $data = sanitize_plain_fields($data, ['description_ar', 'description_en']);
        if (empty($data['slug']) && !empty($data['name_en'])) {
            $data['slug'] = unique_slug('brands', $data['name_en']);
        }
        if (isset($data['logo'])) {
            $data['logo'] = $this->fileUploadService->upload($data['logo'], 'brands' , $data['name_en']);
        }
        return Brand::create($data);
    }

    public function updateBrand($id, $data)
    {
        $brand = Brand::findOrFail($id);
        $data = sanitize_plain_fields($data, ['description_ar', 'description_en']);
        if (array_key_exists('slug', $data) && empty($data['slug'])) {
            $data['slug'] = unique_slug('brands', $data['name_en'] ?? $brand->name_en, $brand->id);
        } elseif (!array_key_exists('slug', $data) && empty($brand->slug)) {
            $data['slug'] = unique_slug('brands', $data['name_en'] ?? $brand->name_en, $brand->id);
        }
        if (isset($data['logo'])) {
            $data['logo'] = $this->fileUploadService->updateImage($brand->logo, $data['logo'], 'brands', $data['name_en']);
        }
        $brand->update($data);
        return $brand;
    }

    public function getBrandById($id)
    {
        return Brand::findOrFail($id);
    }

    public function deleteBrand($id)
    {
        $brand = Brand::findOrFail($id);
        if ($brand->logo) {
            Storage::disk('public')->delete($brand->logo);
        }
        return $brand->delete();
    }
}
