<?php

namespace App\Http\Controllers\Website;


use App\Http\Controllers\Controller;
use App\Http\Requests\Website\Product\GetListRequest;
use App\Http\Resources\Website\ProductResource;
use App\Services\Website\ProductService;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    protected $productService;

    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    public function index(GetListRequest $request)
    {
        $products = $this->productService->getProducts($request->validated());
        return ProductResource::collection($products);
    }

    public function show($selector)
    {
         $product = $this->productService->getProduct($selector);
         return (new ProductResource($product))->withMedia();
    }

    public function similar(Request $request, $selector)
    {
        $limit = min(max((int) $request->query('limit', 10), 1), 20);
        $products = $this->productService->getSimilarProducts($selector, $limit);

        return ProductResource::collection($products);
    }
}
