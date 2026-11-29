<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\PaginatedListRequest;
use App\Http\Resources\Website\CategoryResource;
use App\Http\Resources\Website\ProductResource;
use App\Services\Website\CategoryService;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categoryService) {}

    public function index()
    {
        $categories = $this->categoryService->getTree();

        return CategoryResource::collection($categories);
    }

    public function show(PaginatedListRequest $request, string $slug)
    {
        $limit = (int) ($request->validated()['limit'] ?? 12);
        $data = $this->categoryService->getBySlug($slug, $limit);
        $paginatedProducts = ProductResource::collection($data['products'])
            ->response()
            ->getData(true);

        return response()->json([
            'data' => [
                'category' => new CategoryResource($data['category']),
                'children' => CategoryResource::collection($data['children']),
                'siblings' => CategoryResource::collection($data['siblings']),
                'products' => $paginatedProducts,
                'total' => $data['products']->total(),
            ],
        ]);
    }
}
