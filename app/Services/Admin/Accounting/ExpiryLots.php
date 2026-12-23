<?php

namespace App\Services\Admin\Accounting;

/**
 * Which expiry dates are still on the shelf, found by replaying one product's stock history on the assumption
 * that the soonest date is shipped first. Units without a date are treated as the oldest.
 */
class ExpiryLots
{
    /** Movement types that bring in a new lot. */
    public const RECEIPTS = ['PURCHASE_IN', 'OPENING_STOCK', 'ADJUSTMENT', 'ORDER_LEFTOVER', 'ORDER_RELEASE'];

    /** How far ahead a date counts as expiring soon. */
    public const WARNING_MONTHS = 6;

    /**
     * @param  iterable<array<string, mixed>|object>  $movements  one product's, oldest first
     * @return array<int, array{expiry_date:?string, quantity:int, movement_id:int}>  soonest first, undated last
     */
    public static function fromMovements(iterable $movements): array
    {
        $movements = collect($movements)->map(fn ($m) => (array) (is_object($m) && method_exists($m, 'getAttributes') ? $m->getAttributes() : $m));
        // A voided purchase never happened.
        $voided = $movements->where('type', 'PURCHASE_VOID')->pluck('purchase_line_id')->filter()->flip();

        $lots = [];
        $sold = [];

        foreach ($movements as $m) {
            if ($m['purchase_line_id'] !== null && $voided->has($m['purchase_line_id'])) {
                continue;
            }

            $quantity = (int) $m['quantity'];
            $date = $m['expiry_date'] === null ? null : substr((string) $m['expiry_date'], 0, 10);
            $lot = ['expiry_date' => $date, 'quantity' => $quantity, 'movement_id' => (int) $m['id']];

            if ($m['type'] === 'SALE_RETURN') {
                // A return either states its date (bought for that order) or undoes the latest sales.
                while ($date === null && $quantity > 0 && $sold) {
                    $last = array_pop($sold);
                    $back = min($quantity, $last['quantity']);
                    $lots[] = ['quantity' => $back] + $last;
                    $quantity -= $back;
                    if ($last['quantity'] > $back) {
                        $sold[] = ['quantity' => $last['quantity'] - $back] + $last;
                    }
                }
                if ($quantity > 0) {
                    $lots[] = ['quantity' => $quantity] + $lot;
                }
            } elseif ($quantity > 0 && in_array($m['type'], self::RECEIPTS, true)) {
                $lots[] = $lot;
            } elseif ($quantity < 0) {
                $taken = self::take($lots, -$quantity);
                if ($m['type'] === 'SALE_OUT') {
                    array_push($sold, ...$taken);
                }
            }
        }

        // Returned units rejoin the lot they left.
        $merged = [];
        foreach ($lots as $lot) {
            $key = $lot['movement_id'].'|'.$lot['expiry_date'];
            isset($merged[$key]) ? $merged[$key]['quantity'] += $lot['quantity'] : $merged[$key] = $lot;
        }

        $merged = array_values($merged);
        usort($merged, fn ($a, $b) => [$a['expiry_date'] === null, $a['expiry_date'], $a['movement_id']] <=> [$b['expiry_date'] === null, $b['expiry_date'], $b['movement_id']]);

        return $merged;
    }

    /**
     * Removes units, undated first and then the soonest date.
     *
     * @param  array<int, array<string, mixed>>  $lots
     * @return array<int, array<string, mixed>>  what was taken
     */
    private static function take(array &$lots, int $quantity): array
    {
        usort($lots, fn ($a, $b) => [$a['expiry_date'] ?? '', $a['movement_id']] <=> [$b['expiry_date'] ?? '', $b['movement_id']]);
        $taken = [];

        while ($quantity > 0 && $lots) {
            $use = min($quantity, $lots[0]['quantity']);
            $taken[] = ['quantity' => $use] + $lots[0];
            $lots[0]['quantity'] -= $use;
            $quantity -= $use;
            if ($lots[0]['quantity'] === 0) {
                array_shift($lots);
            }
        }

        return $taken;
    }
}
