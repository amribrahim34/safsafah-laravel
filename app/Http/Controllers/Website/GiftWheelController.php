<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\GiftWheel\SpinGiftWheelRequest;
use App\Http\Resources\Website\GiftWheelPrizeResource;
use App\Models\GiftWheelSpin;
use App\Services\GiftWheel\GiftWheelService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class GiftWheelController extends Controller
{
    public function __construct(private GiftWheelService $service) {}

    /** The active slices in drawing order (labels and colours only). */
    public function prizes()
    {
        $enabled = $this->service->isEnabled();

        return GiftWheelPrizeResource::collection($enabled ? $this->service->activePrizes() : collect())
            ->additional(['meta' => ['enabled' => $enabled]]);
    }

    public function spin(SpinGiftWheelRequest $request): JsonResponse
    {
        if (! $this->service->isEnabled()) {
            return response()->json(['message' => __('website/gift_wheel.disabled')], 403);
        }

        $prizes = $this->service->activePrizes();
        if ($prizes->where('weight', '>', 0)->isEmpty()) {
            return response()->json(['message' => __('website/gift_wheel.no_prizes')], 503);
        }

        try {
            $result = $this->service->spin(
                $request->spinEmail(),
                $request->customer(),
                $request->validated('mobile'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (LockTimeoutException) {
            return response()->json(['message' => __('website/gift_wheel.busy')], 429);
        }

        $spin = $result['spin'];
        $won = $spin->code !== null;
        $codeStatus = $this->service->codeStatus($spin);

        $message = match (true) {
            $result['already_spun'] => __('website/gift_wheel.'.match ($codeStatus) {
                'active' => 'already_spun_same_code',
                'used' => 'already_spun_used',
                'expired' => 'already_spun_expired',
                default => 'already_spun',
            }, [
                'date' => $spin->created_at->copy()->addDays(GiftWheelService::COOLDOWN_DAYS)->toDateString(),
            ]),
            $won => __('website/gift_wheel.won', ['prize' => $this->label($spin)]),
            default => __('website/gift_wheel.lost'),
        };

        return response()->json([
            'message' => $message,
            'data' => $this->payload($spin, $prizes, $result['already_spun']),
        ], $result['already_spun'] ? 200 : 201);
    }

    private function payload(GiftWheelSpin $spin, Collection $prizes, bool $alreadySpun): array
    {
        return [
            'already_spun' => $alreadySpun,
            'won' => $spin->code !== null,
            'slice_index' => $this->service->sliceIndex($spin, $prizes),
            'prize' => [
                'id' => $spin->gift_wheel_prize_id,
                'label' => $this->label($spin),
                'type' => $spin->prize_type,
                'value' => $spin->prize_value,
            ],
            // A used or expired code is not handed out again, or it looks like a new prize.
            'code' => $this->service->codeStatus($spin) === 'active' ? $spin->code : null,
            'code_status' => $this->service->codeStatus($spin),
            'expires_at' => $spin->expires_at?->toIso8601String(),
            'spun_at' => $spin->created_at->toIso8601String(),
            'next_spin_at' => $spin->created_at->copy()->addDays(GiftWheelService::COOLDOWN_DAYS)->toIso8601String(),
        ];
    }

    private function label(GiftWheelSpin $spin): string
    {
        return app()->getLocale() === 'ar' ? $spin->prize_label_ar : $spin->prize_label_en;
    }
}
