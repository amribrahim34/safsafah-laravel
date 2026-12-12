<?php

namespace App\Http\Controllers\Admin;

use App\Exports\GiftWheelSpinsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GiftWheel\GetGiftWheelSpinsRequest;
use App\Http\Resources\Admin\GiftWheelSpinResource;
use App\Services\Admin\GiftWheelAdminService;
use Maatwebsite\Excel\Facades\Excel;

class GiftWheelSpinController extends Controller
{
    public function __construct(private GiftWheelAdminService $service) {}

    public function index(GetGiftWheelSpinsRequest $request)
    {
        $filters = $request->validated();

        $spins = $this->service->spinsQuery($filters)
            ->with(['user:id,name', 'promoCode:id,times_used'])
            ->paginate($filters['per_page'] ?? 15);

        return GiftWheelSpinResource::collection($spins)->additional([
            'totals' => $this->service->totals($filters),
        ]);
    }

    public function export(GetGiftWheelSpinsRequest $request)
    {
        return Excel::download(
            new GiftWheelSpinsExport($request->validated()),
            'gift_wheel_spins_'.now()->format('Y_m_d_His').'.xlsx'
        );
    }
}
