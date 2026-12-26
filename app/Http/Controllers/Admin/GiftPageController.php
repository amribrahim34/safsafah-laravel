<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveGiftPageRequest;
use App\Http\Resources\Admin\GiftPageResource;
use App\Models\Setting;
use App\Services\Admin\GiftPageService;
use App\Support\GiftPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GiftPageController extends Controller
{
    private const PICTURE = 'required|image|mimes:png,webp,jpg,jpeg|max:1024|dimensions:max_width=2000,max_height=2000';

    public function __construct(private readonly GiftPageService $pages) {}

    public function index()
    {
        return GiftPageResource::collection($this->pages->all());
    }

    public function show(int $giftPage): GiftPageResource
    {
        return new GiftPageResource($this->pages->find($giftPage));
    }

    public function store(SaveGiftPageRequest $request): JsonResponse
    {
        return (new GiftPageResource($this->pages->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveGiftPageRequest $request, int $giftPage): GiftPageResource
    {
        return new GiftPageResource($this->pages->update($giftPage, $request->validated()));
    }

    public function reorder(Request $request): Response
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|distinct']);
        $this->pages->reorder($data['ids']);

        return response()->noContent();
    }

    public function destroy(int $giftPage): Response
    {
        $this->pages->delete($giftPage);

        return response()->noContent();
    }

    /** A cut-out for a hero or a box's contents. */
    public function upload(Request $request): JsonResponse
    {
        $request->validate(['image' => self::PICTURE]);

        return response()->json(['data' => GiftPages::picture($this->storePicture($request))], 201);
    }

    /** The photo of the real wrapped box, shared by every page. */
    public function setWrappedImage(Request $request): JsonResponse
    {
        $request->validate(['image' => self::PICTURE]);
        $picture = $this->storePicture($request);
        Setting::firstOrCreate([])->update(['gift_wrapped_image' => $picture]);

        return response()->json(['data' => GiftPages::picture($picture)]);
    }

    public function removeWrappedImage(): Response
    {
        Setting::firstOrCreate([])->update(['gift_wrapped_image' => null]);

        return response()->noContent();
    }

    private function storePicture(Request $request): array
    {
        return GiftPages::sized($request->file('image')->store(GiftPages::FOLDER, 'public'));
    }
}
