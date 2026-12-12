<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GiftWheel\StoreGiftWheelPrizeRequest;
use App\Http\Requests\Admin\GiftWheel\UpdateGiftWheelPrizeRequest;
use App\Http\Resources\Admin\GiftWheelPrizeResource;
use App\Models\GiftWheelPrize;

class GiftWheelPrizeController extends Controller
{
    /** All slices in drawing order, with the total active weight for computing each chance. */
    public function index()
    {
        $prizes = GiftWheelPrize::query()->withCount('spins')->ordered()->get();

        return GiftWheelPrizeResource::collection($prizes)->additional([
            'meta' => ['total_active_weight' => (int) $prizes->where('is_active', true)->sum('weight')],
        ]);
    }

    public function store(StoreGiftWheelPrizeRequest $request)
    {
        $prize = GiftWheelPrize::create($request->prizeData());

        return (new GiftWheelPrizeResource($prize->loadCount('spins')))->response()->setStatusCode(201);
    }

    public function show(GiftWheelPrize $giftWheelPrize)
    {
        return new GiftWheelPrizeResource($giftWheelPrize->loadCount('spins'));
    }

    public function update(UpdateGiftWheelPrizeRequest $request, GiftWheelPrize $giftWheelPrize)
    {
        $giftWheelPrize->update($request->prizeData());

        return new GiftWheelPrizeResource($giftWheelPrize->fresh()->loadCount('spins'));
    }

    /** Past spins keep their prize snapshot; only the link to the slice is cleared. */
    public function destroy(GiftWheelPrize $giftWheelPrize)
    {
        $giftWheelPrize->delete();

        return response()->noContent();
    }
}
