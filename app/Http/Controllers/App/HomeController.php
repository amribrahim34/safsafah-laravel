<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\BrandResource;
use App\Http\Resources\App\CategoryResource;
use App\Http\Resources\App\ProductResource;
use Illuminate\Http\Request;
use App\Services\Website\HomeSectionsService;
use App\Services\Website\HomeService;

class HomeController extends Controller
{
    protected $homeService;

    protected $sectionsService;

    public function __construct(HomeService $homeService, HomeSectionsService $sectionsService)
    {
        $this->homeService = $homeService;
        $this->sectionsService = $sectionsService;
    }

    public function index()
    {
        $data = $this->homeService->getHomeData();

        // Wrap raw models in API resources so the /home payload exposes the
        // same camelCase contract as the dedicated home endpoints.
        return response()->json([
            'data' => [
                'sliders'          => $data['sliders'],
                'categories'       => CategoryResource::collection($data['categories']),
                'brands'           => BrandResource::collection($data['brands']),
                'featuredProducts' => ProductResource::collection($data['featuredProducts']),
                'newArrivals'      => ProductResource::collection($data['newArrivals']),
            ],
        ]);
    }

    /**
     * The curated product sections shown on the home page, in order, each with its first
     * products. `categoryIds` / `brandIds` are the filters that open the same list in the catalog.
     */
    public function sections()
    {
        $sections = array_map(fn (array $section) => [
            'key' => $section['key'],
            'kind' => $section['kind'],
            'id' => $section['id'],
            'titleAr' => $section['titleAr'],
            'titleEn' => $section['titleEn'],
            'categoryIds' => $section['categoryIds'],
            'brandIds' => $section['brandIds'],
            'products' => ProductResource::collection($section['products']),
        ], $this->sectionsService->getSections());

        return response()->json(['data' => $sections]);
    }

    public function newArrivals()
    {
        $data = $this->homeService->getNewArrivals();
        return response()->json(['data' => ProductResource::collection($data)]);
    }

    public function categories()
    {
        $data = $this->homeService->getCategories();
        return response()->json(['data' => CategoryResource::collection($data)]);
    }

    public function brands()
    {
        $data = $this->homeService->getBrands();
        return response()->json(['data' => BrandResource::collection($data)]);
    }

    public function bestSellers()
    {
        $data = $this->homeService->getBestSellers();
        return response()->json(['data' => ProductResource::collection($data)]);
    }
}
