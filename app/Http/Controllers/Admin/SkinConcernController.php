<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetSkinConcernsRequest;
use App\Http\Requests\Admin\StoreSkinConcernRequest;
use App\Http\Requests\Admin\UpdateSkinConcernRequest;
use App\Http\Resources\Admin\SkinConcernResource;
use App\Services\Admin\SkinConcernService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SkinConcernController extends Controller
{
    public function __construct(private SkinConcernService $skinConcernService) {}

    /**
     * Display a listing of the resource.
     */
    public function index(GetSkinConcernsRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $skinConcerns = $this->skinConcernService->getAllSkinConcernsPagenated(
            $validated['search'] ?? null,
            array_key_exists('is_active', $validated) ? $validated['is_active'] : null,
            (int) ($validated['limit'] ?? 10),
            $validated['target'] ?? null
        );

        return SkinConcernResource::collection($skinConcerns);
    }

    /**
     * Get all skin concerns for select dropdown (unpaginated).
     */
    public function select(\Illuminate\Http\Request $request): AnonymousResourceCollection
    {
        $target = in_array($request->query('target'), \App\Support\CareTarget::ATTRIBUTE_TARGETS, true)
            ? $request->query('target')
            : null;
        $skinConcerns = $this->skinConcernService->getAllSkinConcernsForSelect($target);

        return SkinConcernResource::collection($skinConcerns);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSkinConcernRequest $request): SkinConcernResource
    {
        $skinConcern = $this->skinConcernService->createSkinConcern($request->validated());

        return new SkinConcernResource($skinConcern);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): SkinConcernResource
    {
        $skinConcern = $this->skinConcernService->getSkinConcernById($id);

        return new SkinConcernResource($skinConcern);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSkinConcernRequest $request, string $id): SkinConcernResource
    {
        $skinConcern = $this->skinConcernService->updateSkinConcern($id, $request->validated());

        return new SkinConcernResource($skinConcern);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): Response
    {
        $this->skinConcernService->deleteSkinConcern($id);

        return response()->noContent();
    }
}
