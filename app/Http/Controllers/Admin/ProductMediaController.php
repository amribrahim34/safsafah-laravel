<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DestroyProductMediaRequest;
use App\Http\Requests\Admin\ReorderProductMediaRequest;
use App\Http\Requests\Admin\SetPrimaryProductMediaRequest;
use App\Http\Requests\Admin\StoreProductMediaRequest;
use App\Http\Requests\Admin\UpdateProductMediaRequest;
use App\Http\Resources\Admin\ProductMediaResource;
use App\Services\Admin\ProductMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductMediaController extends Controller
{
    public function __construct(protected ProductMediaService $mediaService) {}

    public function store(StoreProductMediaRequest $request, string $product): JsonResponse
    {
        $created = $this->mediaService->uploadMedia(
            $product,
            $request->file('files', []),
            $request->input('alt_ar', []),
            $request->input('alt_en', [])
        );

        return ProductMediaResource::collection($created)
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProductMediaRequest $request, string $product, string $media): ProductMediaResource
    {
        $updated = $this->mediaService->updateMetadata($product, $media, $request->validated());

        return new ProductMediaResource($updated);
    }

    public function reorder(ReorderProductMediaRequest $request, string $product): AnonymousResourceCollection
    {
        $ordered = $this->mediaService->reorder($product, $request->validated()['ids']);

        return ProductMediaResource::collection($ordered);
    }

    public function setPrimary(SetPrimaryProductMediaRequest $request, string $product, string $media): ProductMediaResource
    {
        $updated = $this->mediaService->setPrimary($product, $media);

        return new ProductMediaResource($updated);
    }

    public function destroy(DestroyProductMediaRequest $request, string $product, string $media): Response
    {
        $this->mediaService->delete($product, $media);

        return response()->noContent();
    }
}
