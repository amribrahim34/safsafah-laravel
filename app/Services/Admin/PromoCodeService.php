<?php

namespace App\Services\Admin;

use App\Models\PromoCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PromoCodeService
{
    public function getAllPromoCodesPaginated($search = null, bool $unassignedOnly = false)
    {
        return PromoCode::query()
            ->with('collaborator.user')
            ->search($search)
            ->when($unassignedOnly, fn ($q) => $q->whereNull('collaborator_id'))
            ->paginate(10);
    }

    public function getPromoCodeById($id): PromoCode
    {
        return PromoCode::query()
            ->with('collaborator.user')
            ->withCount('orders')
            ->withSum('orders', 'total')
            ->findOrFail($id);
    }

    /**
     * Get paginated orders that used the given promo code along with their total sum.
     *
     * @return array{orders: LengthAwarePaginator, total_sum: float}
     */
    public function getPromoCodeOrders(int|string $id, int $perPage = 15): array
    {
        $promoCode = PromoCode::findOrFail($id);

        $ordersQuery = $promoCode->orders()
            ->with(['user'])
            ->latest();

        $totalSum = (float) $promoCode->orders()->sum('total');

        return [
            'orders' => $ordersQuery->paginate($perPage),
            'total_sum' => round($totalSum, 2),
        ];
    }

    public function createPromoCode($data)
    {
        return PromoCode::create($data)->load('collaborator.user');
    }

    public function updatePromoCode($id, $data)
    {
        $promoCode = PromoCode::findOrFail($id);
        $promoCode->update($data);
        return $promoCode->load('collaborator.user');
    }

    public function deletePromoCode($id)
    {
        $promoCode = PromoCode::findOrFail($id);
        return $promoCode->delete();
    }
}
