<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveBoxRequest;
use App\Http\Resources\Admin\BoxResource;
use App\Services\Admin\BoxService;
use App\Support\GiftBoxes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BoxController extends Controller
{
    public function __construct(private readonly BoxService $boxes) {}

    public function index()
    {
        return BoxResource::collection($this->boxes->all())->additional(['meta' => GiftBoxes::settings()]);
    }

    /** The products the form may put in a box of this brand, with what each costs from a supplier. */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate(['brand_id' => 'required|integer|exists:brands,id']);

        return response()->json([
            'data' => $this->boxes->brandProducts((int) $data['brand_id']),
            'meta' => GiftBoxes::settings(),
        ]);
    }

    public function show(int $box): BoxResource
    {
        return new BoxResource($this->boxes->find($box));
    }

    public function store(SaveBoxRequest $request): JsonResponse
    {
        return (new BoxResource($this->boxes->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveBoxRequest $request, int $box): BoxResource
    {
        return new BoxResource($this->boxes->update($box, $request->validated()));
    }

    public function reorder(Request $request): Response
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|distinct']);
        $this->boxes->reorder($data['ids']);

        return response()->noContent();
    }

    public function destroy(int $box): Response
    {
        $this->boxes->delete($box);

        return response()->noContent();
    }
}
