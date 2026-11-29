<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\PaginatedListRequest;
use App\Http\Resources\Website\BrandResource;
use App\Http\Resources\Website\ProductResource;
use App\Services\Website\BrandService;

class BrandController extends Controller
{
    public function __construct(private BrandService $brandService) {}

    public function index()
    {
        $brands = $this->brandService->getAllBrands();

        return BrandResource::collection($brands);
    }

    public function show(PaginatedListRequest $request, string $slug)
    {
        $limit = (int) ($request->validated()['limit'] ?? 12);
        $data = $this->brandService->getBySlug($slug, $limit);
        $paginatedProducts = ProductResource::collection($data['products'])
            ->response()
            ->getData(true);

        return response()->json([
            'data' => [
                'brand' => new BrandResource($data['brand']),
                'products' => $paginatedProducts,
                'total' => $data['products']->total(),
            ],
        ]);
    }
}
