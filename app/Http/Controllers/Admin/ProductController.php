<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ProductService;
use App\Http\Requests\Admin\GetProductsRequest;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Http\Resources\Admin\ProductResource;
use App\Models\Product;
use App\Support\ProductSeoTitle;

class ProductController extends Controller
{
    public function __construct(protected ProductService $service)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(GetProductsRequest $request)
    {
        $products = $this->service->getAllProductsPaginated(
            $request->search,
            $request->category_id,
            $request->brand_id,
            $request->filled('is_available') ? $request->boolean('is_available') : null,
            $request->boolean('no_gtin'),
            $request->boolean('no_suppliers'),
            $request->boolean('on_sale'),
            $request->input('product_type'),
        );
        return ProductResource::collection($products);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request)
    {
        $product = $this->service->createProduct($request->validated());
        return $this->withSeo($product);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $product = $this->service->getProductById($id);
        return $this->withSeo($product);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, string $id)
    {
        $product = $this->service->updateProduct($id, $request->validated());
        return $this->withSeo($product);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->service->deleteProduct($id);
        return response()->noContent();
    }

    /** One product with the title its page will show, and any other product showing the same one. */
    private function withSeo(Product $product): ProductResource
    {
        $title = ProductSeoTitle::finalTitle($product);

        $duplicates = Product::query()
            ->whereKeyNot($product->getKey())
            ->get(['id', 'name_ar', 'seo_name_ar', 'seo_name_en'])
            ->filter(fn (Product $other) => ProductSeoTitle::finalTitle($other) === $title)
            ->modelKeys();

        return (new ProductResource($product))->additional([
            'seo' => [
                'page_title_ar' => $title,
                'page_title_length' => mb_strlen($title),
                'duplicate_product_ids' => array_values($duplicates),
            ],
        ]);
    }
}
