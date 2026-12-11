<?php

namespace App\Services\Admin;

use App\Enums\OrderStatusEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use App\Services\Admin\Sourcing\SupplierPlan;
use App\Services\Admin\Sourcing\SupplierPlanLine;
use Illuminate\Support\Collection;

class SupplierSourcingService
{
    /**
     * Everything still to be bought for orders that have not shipped yet, grouped by supplier.
     *
     * @return array{
     *     statuses: array<int, string>,
     *     orders_count: int,
     *     products_count: int,
     *     total_quantity: int,
     *     plans: Collection<int, SupplierPlan>,
     *     unsourced: Collection<int, array{product: Product, quantity: int, orders_count: int, carrying_suppliers_count: int}>
     * }
     */
    public function getPendingOrdersSourcing(): array
    {
        $demand = OrderItem::query()
            ->whereNotNull('product_id')
            ->whereHas('order', fn ($q) => $q->whereIn('status', OrderStatusEnum::needingSourcingValues()))
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as quantity, COUNT(DISTINCT order_id) as orders_count')
            ->get()
            ->keyBy('product_id');

        $quantities = $demand->map(fn ($row) => (int) $row->quantity);
        $plans = $this->buildPlans($quantities);

        return [
            'statuses'       => OrderStatusEnum::needingSourcingValues(),
            'orders_count'   => $this->countPendingOrders(),
            'products_count' => $quantities->count(),
            'total_quantity' => (int) $quantities->sum(),
            'plans'          => $plans,
            'unsourced'      => $this->findUnsourced($demand, $plans),
        ];
    }

    /**
     * What each supplier could provide of one order, and for how much.
     *
     * @return Collection<int, SupplierPlan>
     */
    public function getOrderAvailability(int|string $orderId): Collection
    {
        $order = Order::with('items')->findOrFail($orderId);

        $quantities = $order->items
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->map(fn (Collection $items) => (int) $items->sum('quantity'));

        return $this->buildPlans($quantities);
    }

    /**
     * Group the prices of the needed products by active supplier, best candidates first:
     * suppliers that cover everything, then the widest coverage, then the lowest cost.
     *
     * @param  Collection<int, int>  $quantities  product_id => quantity needed
     * @return Collection<int, SupplierPlan>
     */
    private function buildPlans(Collection $quantities): Collection
    {
        if ($quantities->isEmpty()) {
            return collect();
        }

        $prices = ProductSupplierPrice::query()
            ->with(['supplier', 'product'])
            ->whereIn('product_id', $quantities->keys())
            ->whereHas('supplier', fn ($q) => $q->active())
            ->get();

        return $prices
            ->groupBy('supplier_id')
            ->map(fn (Collection $supplierPrices) => new SupplierPlan(
                $supplierPrices->first()->supplier,
                $supplierPrices
                    ->map(fn (ProductSupplierPrice $price) => new SupplierPlanLine($price, $quantities[$price->product_id]))
                    ->sortBy(fn (SupplierPlanLine $line) => $line->price->product?->name_ar)
                    ->values(),
                $quantities->count(),
            ))
            ->sort(fn (SupplierPlan $a, SupplierPlan $b) => [$b->isComplete(), $b->availableCount(), $a->availableTotal()]
                <=> [$a->isComplete(), $a->availableCount(), $b->availableTotal()])
            ->values();
    }

    /**
     * Needed products that no active supplier has in stock right now.
     *
     * @param  Collection<int, OrderItem>  $demand
     * @param  Collection<int, SupplierPlan>  $plans
     * @return Collection<int, array{product: Product, quantity: int, orders_count: int, carrying_suppliers_count: int}>
     */
    private function findUnsourced(Collection $demand, Collection $plans): Collection
    {
        $availableProductIds = $plans
            ->flatMap(fn (SupplierPlan $plan) => $plan->availableLines()->map(fn (SupplierPlanLine $line) => $line->price->product_id))
            ->unique();

        $carryingCounts = $plans
            ->flatMap(fn (SupplierPlan $plan) => $plan->lines->map(fn (SupplierPlanLine $line) => $line->price->product_id))
            ->countBy();

        $missingIds = $demand->keys()->diff($availableProductIds);
        $products = Product::query()->whereIn('id', $missingIds)->get()->keyBy('id');

        return $missingIds
            ->filter(fn ($productId) => $products->has($productId))
            ->map(fn ($productId) => [
                'product'                  => $products[$productId],
                'quantity'                 => (int) $demand[$productId]->quantity,
                'orders_count'             => (int) $demand[$productId]->orders_count,
                'carrying_suppliers_count' => (int) ($carryingCounts[$productId] ?? 0),
            ])
            ->sortBy(fn (array $row) => $row['product']->name_ar)
            ->values();
    }

    private function countPendingOrders(): int
    {
        return Order::query()
            ->whereIn('status', OrderStatusEnum::needingSourcingValues())
            ->count();
    }
}
