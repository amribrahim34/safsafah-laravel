<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetActiveIngredientsRequest;
use App\Http\Requests\Admin\StoreActiveIngrediantRequest;
use App\Http\Requests\Admin\UpdateActiveIngrediantRequest;
use App\Http\Resources\Admin\ActiveIngrediantResource;
use App\Services\Admin\ActiveIngrediantService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ActiveIngrediantController extends Controller
{
    public function __construct(protected ActiveIngrediantService $service) {}

    /**
     * Display a listing of the resource.
     */
    public function index(GetActiveIngredientsRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $ingredients = $this->service->getAllActiveIngredientsPagenated(
            $validated['search'] ?? null,
            array_key_exists('is_active', $validated) ? $validated['is_active'] : null,
            (int) ($validated['limit'] ?? 10)
        );

        return ActiveIngrediantResource::collection($ingredients);
    }

    /**
     * Get all active ingredients for select dropdown (unpaginated).
     */
    public function select(): AnonymousResourceCollection
    {
        $ingredients = $this->service->getAllActiveIngredientsForSelect();

        return ActiveIngrediantResource::collection($ingredients);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreActiveIngrediantRequest $request): ActiveIngrediantResource
    {
        $ingredient = $this->service->createActiveIngredient($request->validated());

        return new ActiveIngrediantResource($ingredient);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): ActiveIngrediantResource
    {
        $ingredient = $this->service->getActiveIngredientById($id);

        return new ActiveIngrediantResource($ingredient);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateActiveIngrediantRequest $request, string $id): ActiveIngrediantResource
    {
        $ingredient = $this->service->updateActiveIngredient($id, $request->validated());

        return new ActiveIngrediantResource($ingredient);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): Response
    {
        $this->service->deleteActiveIngredient($id);

        return response()->noContent();
    }
}
