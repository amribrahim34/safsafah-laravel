<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\PromoCodeService;
use App\Http\Requests\Admin\GetPromoCodesRequest;
use App\Http\Requests\Admin\StorePromoCodeRequest;
use App\Http\Requests\Admin\UpdatePromoCodeRequest;
use App\Http\Resources\Admin\OrderResource;
use App\Http\Resources\Admin\PromoCodeResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PromoCodeController extends Controller
{
    public function __construct(protected PromoCodeService $service)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(GetPromoCodesRequest $request)
    {
        $promoCodes = $this->service->getAllPromoCodesPaginated($request->search, $request->boolean('unassigned'));
        return PromoCodeResource::collection($promoCodes);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePromoCodeRequest $request)
    {
        $promoCode = $this->service->createPromoCode($request->validated());
        return new PromoCodeResource($promoCode);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $promoCode = $this->service->getPromoCodeById($id);
        return new PromoCodeResource($promoCode);
    }

    /**
     * Display paginated orders that used the specified promo code and their total sum.
     */
    public function orders(Request $request, string $id): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->input('per_page', 15), 100));
        $result = $this->service->getPromoCodeOrders($id, $perPage);

        return OrderResource::collection($result['orders'])->additional([
            'orders_total_sum' => $result['total_sum'],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePromoCodeRequest $request, string $id)
    {
        $promoCode = $this->service->updatePromoCode($id, $request->validated());
        return new PromoCodeResource($promoCode);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->service->deletePromoCode($id);
        return response()->noContent();
    }
}
