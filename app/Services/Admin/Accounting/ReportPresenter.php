<?php

namespace App\Services\Admin\Accounting;

use App\Support\Money;

/**
 * Reports are computed in piastres; the API speaks pounds. This converts a report array in one pass.
 */
class ReportPresenter
{
    /** Keys whose integer value is money. */
    private const MONEY_KEYS = [
        'debit', 'credit', 'balance', 'total', 'previous_total',
        'total_debit', 'total_credit', 'total_assets', 'total_liabilities', 'total_equity', 'current_earnings',
        'total_revenue', 'total_cogs', 'gross_profit', 'total_expenses', 'net_profit',
        'opening_balance', 'closing_balance',
        'outstanding', 'inventory_value', 'avg_cost', 'pool_value', 'earmarked_value', 'subledger_value', 'ledger_balance', 'difference',
        'sales', 'discounts', 'shipping_income', 'net_revenue', 'cogs', 'shipping_cost', 'commission', 'profit', 'revenue', 'cost', 'total_cost', 'total_profit', 'overdue_amount',
    ];

    /** Keys holding {month => amount} maps (or maps of those). */
    private const MONEY_MAP_KEYS = ['months', 'month_totals'];

    public static function pounds(array $report): array
    {
        return self::walk($report, null, false);
    }

    private static function walk(mixed $value, ?string $key, bool $inMoneyMap): mixed
    {
        if (is_array($value)) {
            $out = [];
            // Rows stay money-aware only below a month map; a section name (revenue...) inside month_totals is still a map.
            $mapHere = $inMoneyMap || in_array($key, self::MONEY_MAP_KEYS, true);

            foreach ($value as $k => $v) {
                $out[$k] = self::walk($v, is_string($k) ? $k : $key, $mapHere);
            }

            return $out;
        }

        if (is_int($value) && ($inMoneyMap || in_array($key, self::MONEY_KEYS, true))) {
            return Money::toPounds($value);
        }

        return $value;
    }
}
