<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Resources\Website\BoxResource;
use App\Models\Box;
use App\Support\GiftBoxes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The public gift boxes, for the website and the mobile app. */
class BoxController extends Controller
{
    private const RELATIONS = ['brand:id,name_ar,name_en,logo', 'skinType:id,name_ar,name_en', 'items.product'];

    public function index(Request $request): JsonResponse
    {
        $skinTypeId = (int) $request->query('skinTypeId');
        $settings = GiftBoxes::ready() ? GiftBoxes::settings() : null;

        $boxes = $settings
            ? Box::query()->active()->ordered()->with(self::RELATIONS)
                ->when($skinTypeId, fn ($q) => $q->where('skin_type_id', $skinTypeId))
                ->limit(60)->get()
            : collect();

        return response()->json([
            'data' => $boxes->map(fn (Box $box) => BoxResource::make($box)->withPackaging($settings['packaging_price'])->resolve())->all(),
            'meta' => $this->meta($settings),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        abort_unless(GiftBoxes::ready(), 404);

        $settings = GiftBoxes::settings();
        $box = Box::query()->active()->with(self::RELATIONS)->where('slug', $slug)->firstOrFail();

        return response()->json([
            'data' => BoxResource::make($box)->withPackaging($settings['packaging_price'])->resolve(),
            'meta' => $this->meta($settings),
        ]);
    }

    /** What the box form needs: today's date in Cairo and whether it can go to their address. */
    private function meta(?array $settings): array
    {
        return [
            // Installed app builds still read this, and assume a waiting period when it is missing.
            'minLeadDays' => 0,
            'earliestDate' => GiftBoxes::today(),
            'prepayDetails' => $settings['prepay_details'] ?? null,
        ];
    }
}
