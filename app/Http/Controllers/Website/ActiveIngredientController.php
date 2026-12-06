<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\SeoLandingShowRequest;
use App\Http\Resources\Website\ActiveIngredientResource;
use App\Http\Resources\Website\ProductResource;
use App\Http\Resources\Website\SeoLandingDetailResource;
use App\Services\Website\SeoLandingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActiveIngredientController extends Controller
{
    public function __construct(private SeoLandingService $seoLandingService) {}

    public function index(): AnonymousResourceCollection
    {
        $ingredients = $this->seoLandingService->getActiveIngredients();

        return ActiveIngredientResource::collection($ingredients);
    }

    public function show(SeoLandingShowRequest $request, string $slug): JsonResponse
    {
        $data = $this->seoLandingService->getActiveIngredientBySlug($slug, $request->validated());
        $paginatedProducts = ProductResource::collection($data['products'])
            ->response()
            ->getData(true);

        return response()->json([
            'data' => [
                'activeIngredient' => new SeoLandingDetailResource($data['entity'], $data['hydrated']),
                'products' => $paginatedProducts,
                'total' => $data['products']->total(),
            ],
        ]);
    }
}
