<?php

namespace App\Services\Admin\Sourcing;

use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What buying the required products from one supplier would look like.
 *
 * Lines include products the supplier is currently out of, so a restock is easy to spot;
 * every total and count that answers "what can I actually buy here" only uses available lines.
 */
final class SupplierPlan
{
    /**
     * @param  Collection<int, SupplierPlanLine>  $lines  Products this supplier has a price for.
     * @param  int  $requiredCount  Distinct products needed overall (the denominator for coverage).
     */
    public function __construct(
        public readonly Supplier $supplier,
        public readonly Collection $lines,
        public readonly int $requiredCount,
    ) {
    }

    /** @return Collection<int, SupplierPlanLine> */
    public function availableLines(): Collection
    {
        return $this->lines->filter(fn (SupplierPlanLine $line) => $line->isAvailable())->values();
    }

    public function availableCount(): int
    {
        return $this->availableLines()->count();
    }

    public function unavailableCount(): int
    {
        return $this->lines->count() - $this->availableCount();
    }

    public function availableQuantity(): int
    {
        return (int) $this->availableLines()->sum('quantity');
    }

    public function availableTotal(): float
    {
        return round($this->availableLines()->sum(fn (SupplierPlanLine $line) => $line->total()), 2);
    }

    /** Cost if every product the supplier lists were in stock. */
    public function allTotal(): float
    {
        return round($this->lines->sum(fn (SupplierPlanLine $line) => $line->total()), 2);
    }

    /** True when the supplier can supply every required product right now. */
    public function isComplete(): bool
    {
        return $this->requiredCount > 0 && $this->availableCount() === $this->requiredCount;
    }

    public function meetsMinimumOrder(): bool
    {
        $minAmount = $this->supplier->min_order_amount;
        $minQuantity = $this->supplier->min_order_quantity;

        return ($minAmount === null || $this->availableTotal() >= $minAmount)
            && ($minQuantity === null || $this->availableQuantity() >= $minQuantity);
    }

    /** Oldest check among available lines; null when any of them was never checked. */
    public function oldestCheckedAt(): ?Carbon
    {
        $checks = $this->availableLines()->map(fn (SupplierPlanLine $line) => $line->price->last_checked_at);

        if ($checks->isEmpty() || $checks->contains(null)) {
            return null;
        }

        return $checks->min();
    }
}
