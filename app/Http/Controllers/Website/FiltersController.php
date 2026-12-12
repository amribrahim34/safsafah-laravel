<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\SkinConcernResource;
use App\Http\Resources\Admin\SkinTypesResource;
use App\Http\Resources\Website\ActiveIngredientResource;
use App\Http\Resources\Website\BrandResource;
use App\Http\Resources\Website\CategoryResource;
use App\Services\Website\FilterService;
use Illuminate\Http\Request;

class FiltersController extends Controller
{
    public function __construct(private FilterService $filterService)
    {
        
    }
    public function getCategories()
    {
        $categories = $this->filterService->getCategories();
        return CategoryResource::collection($categories);
    }

    public function getBrands()
    {
        $brands = $this->filterService->getBrands();
        return BrandResource::collection($brands);
    }

    /** ?target=skin or ?target=hair narrows the list; no target keeps both, as before. */
    public function getSkinTypes(Request $request)
    {
        $skinTypes = $this->filterService->getSkinTypes($this->target($request));
        return SkinTypesResource::collection($skinTypes);
    }

    public function getSkinConcerns(Request $request)
    {
        $skinConcerns = $this->filterService->getSkinConcerns($this->target($request));
        return SkinConcernResource::collection($skinConcerns);
    }

    public function getActiveIngredients()
    {
        $activeIngredients = $this->filterService->getActiveIngredients();
        return ActiveIngredientResource::collection($activeIngredients);
    }

    public function getHairTypes(Request $request)
    {
        $request->query->set('target', 'hair');

        return $this->getSkinTypes($request);
    }

    public function getHairConcerns(Request $request)
    {
        $request->query->set('target', 'hair');

        return $this->getSkinConcerns($request);
    }

    private function target(Request $request): ?string
    {
        $target = $request->query('target');

        return in_array($target, \App\Support\CareTarget::ATTRIBUTE_TARGETS, true) ? $target : null;
    }
}
