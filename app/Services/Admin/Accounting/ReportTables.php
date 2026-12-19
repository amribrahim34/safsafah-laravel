<?php

namespace App\Services\Admin\Accounting;

/**
 * Turns a report (already in pounds, see ReportPresenter) into a flat table for Excel and PDF.
 */
class ReportTables
{
    /** @return array{title:string, subtitle:string, headings:array<int,string>, rows:array<int,array<int,mixed>>, bold_rows:array<int,int>} */
    public static function trialBalance(array $r): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['code'], $row['name_en'], $row['name_ar'], $row['debit'] ?: null, $row['credit'] ?: null];
        }
        $rows[] = ['', 'Total', 'الإجمالي', $r['total_debit'], $r['total_credit']];

        return self::table('Trial balance', 'As of '.$r['as_of'], ['Code', 'Account', 'الحساب', 'Debit', 'Credit'], $rows, [count($rows) - 1]);
    }

    public static function profitAndLoss(array $r): array
    {
        $headings = array_merge(['Code', 'Account', 'الحساب'], $r['months'], ['Total']);
        $withPrevious = isset($r['previous']);
        if ($withPrevious) {
            $headings[] = 'Previous period';
        }

        $rows = [];
        $bold = [];

        $section = function (string $en, string $ar, array $items, string $totalKey, array $monthTotals) use (&$rows, &$bold, $r, $withPrevious) {
            $bold[] = count($rows);
            $rows[] = ['', $en, $ar];
            foreach ($items as $item) {
                $line = [$item['code'], $item['name_en'], $item['name_ar']];
                foreach ($r['months'] as $m) {
                    $line[] = $item['months'][$m] ?? 0;
                }
                $line[] = $item['total'];
                if ($withPrevious) {
                    $line[] = $item['previous_total'] ?? 0;
                }
                $rows[] = $line;
            }
            $bold[] = count($rows);
            $line = ['', 'Total '.strtolower($en), 'إجمالي '.$ar];
            foreach ($r['months'] as $m) {
                $line[] = $monthTotals[$m] ?? 0;
            }
            $line[] = $r[$totalKey];
            if ($withPrevious) {
                $line[] = array_sum(array_column($items, 'previous_total'));
            }
            $rows[] = $line;
        };

        $section('Revenue', 'الإيرادات', $r['revenue'], 'total_revenue', $r['month_totals']['revenue']);
        $section('Cost of goods sold', 'تكلفة البضاعة المباعة', $r['cogs'], 'total_cogs', $r['month_totals']['cogs']);

        $bold[] = count($rows);
        $line = ['', 'Gross profit', 'مجمل الربح'];
        foreach ($r['months'] as $m) {
            $line[] = ($r['month_totals']['revenue'][$m] ?? 0) - ($r['month_totals']['cogs'][$m] ?? 0);
        }
        $line[] = $r['gross_profit'];
        if ($withPrevious) {
            $line[] = $r['previous']['gross_profit'];
        }
        $rows[] = $line;

        $section('Expenses', 'المصروفات', $r['expenses'], 'total_expenses', $r['month_totals']['expenses']);

        $bold[] = count($rows);
        $line = ['', 'Net profit', 'صافي الربح'];
        foreach ($r['months'] as $m) {
            $line[] = ($r['month_totals']['revenue'][$m] ?? 0) - ($r['month_totals']['cogs'][$m] ?? 0) - ($r['month_totals']['expenses'][$m] ?? 0);
        }
        $line[] = $r['net_profit'];
        if ($withPrevious) {
            $line[] = $r['previous']['net_profit'];
        }
        $rows[] = $line;

        return self::table('Profit & loss', $r['from'].' → '.$r['to'], $headings, $rows, $bold);
    }

    public static function balanceSheet(array $r): array
    {
        $rows = [];
        $bold = [];

        $group = function (string $en, string $ar, array $items, int|float $total, ?array $extra = null) use (&$rows, &$bold) {
            $bold[] = count($rows);
            $rows[] = ['', $en, $ar, null];
            foreach ($items as $item) {
                $rows[] = [$item['code'], $item['name_en'], $item['name_ar'], $item['balance']];
            }
            if ($extra) {
                $rows[] = $extra;
            }
            $bold[] = count($rows);
            $rows[] = ['', 'Total '.strtolower($en), 'إجمالي '.$ar, $total];
        };

        $group('Assets', 'الأصول', $r['assets'], $r['total_assets']);
        $group('Liabilities', 'الالتزامات', $r['liabilities'], $r['total_liabilities']);
        $group('Equity', 'حقوق الملكية', $r['equity'], $r['total_equity'], ['', 'Net profit (not yet closed to retained earnings)', 'صافي الربح (لم يُرحّل بعد)', $r['current_earnings']]);

        return self::table('Balance sheet', 'As of '.$r['as_of'], ['Code', 'Account', 'الحساب', 'Balance'], $rows, $bold);
    }

    public static function generalLedger(array $r): array
    {
        $rows = [['', $r['from'], 'Opening balance', '', null, null, $r['opening_balance']]];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['reference'], $row['date'], $row['memo'], $row['dimension'], $row['debit'] ?: null, $row['credit'] ?: null, $row['balance']];
        }
        $rows[] = ['', $r['to'], 'Closing balance', '', $r['total_debit'], $r['total_credit'], $r['closing_balance']];

        return self::table(
            'General ledger – '.$r['account']['code'].' '.$r['account']['name_en'],
            $r['from'].' → '.$r['to'],
            ['Entry', 'Date', 'Memo', 'Tag', 'Debit', 'Credit', 'Balance'],
            $rows,
            [0, count($rows) - 1],
        );
    }

    public static function marketing(array $r): array
    {
        $rows = [];
        $bold = [];

        $bold[] = count($rows);
        $rows[] = ['By platform', null];
        foreach ($r['by_account'] as $row) {
            $rows[] = [$row['name_en'], $row['total']];
        }
        $bold[] = count($rows);
        $rows[] = ['By campaign', null];
        foreach ($r['by_campaign'] as $row) {
            $rows[] = [$row['campaign'] ?: '(no campaign)', $row['total']];
        }
        $bold[] = count($rows);
        $rows[] = ['By month', null];
        foreach ($r['by_month'] as $row) {
            $rows[] = [$row['month'], $row['total']];
        }
        $bold[] = count($rows);
        $rows[] = ['Total marketing spend', $r['total']];

        return self::table('Marketing spend', $r['from'].' → '.$r['to'], ['', 'Amount'], $rows, $bold);
    }

    public static function supplierPayables(array $r): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['supplier_name'], $row['bills_count'], $row['oldest_date'], $row['outstanding']];
        }
        $rows[] = ['Total', null, null, $r['outstanding']];

        return self::table('Supplier payables', 'As of '.now()->toDateString(), ['Supplier', 'Unpaid bills', 'Oldest bill', 'Outstanding'], $rows, [count($rows) - 1]);
    }

    public static function inventoryValuation(array $r): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['product_name'], $row['quantity'], $row['avg_cost'], $row['inventory_value']];
        }
        $rows[] = ['Total on the shelf', $r['total_quantity'], null, $r['pool_value']];
        $rows[] = ['Bought for specific orders, not yet charged', null, null, $r['earmarked_value']];
        $rows[] = ['Inventory account in the ledger', null, null, $r['ledger_balance']];
        $rows[] = ['Difference (ledger − detail)', null, null, $r['difference']];

        $n = count($rows);

        return self::table('Inventory valuation', 'As of '.now()->toDateString(), ['Product', 'Quantity', 'Average cost', 'Value'], $rows, [$n - 4, $n - 1]);
    }

    public static function codAgeing(array $r): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['order_id'], $row['customer'], $row['provider'], $row['date'], $row['days'], $row['outstanding']];
        }
        $rows[] = ['Total', null, null, null, null, $r['outstanding']];
        $n = count($rows);
        foreach ($r['buckets'] as $b) {
            $rows[] = ['Aged '.$b['key'].' days', $b['count'].' orders', null, null, null, $b['outstanding']];
        }
        $rows[] = ['COD receivable in the ledger', null, null, null, null, $r['ledger_balance']];
        $rows[] = ['Difference (ledger − orders)', null, null, null, null, $r['difference']];

        return self::table('Courier COD ageing', 'As of '.$r['as_of'], ['Order', 'Customer', 'Courier', 'Completed', 'Days', 'Outstanding'], $rows, [$n - 1, count($rows) - 1]);
    }

    public static function salesProfit(array $r, string $from, string $to): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['order_id'], $row['date'], $row['net_revenue'], $row['cogs'], $row['shipping_cost'], $row['commission'], $row['profit'], $row['cost_complete'] ? '' : 'Missing cost'];
        }
        $s = $r['summary'];
        $rows[] = ['Total', null, $s['net_revenue'], $s['cogs'], $s['shipping_cost'], $s['commission'], $s['profit'], null];

        return self::table('Profit per order', "$from to $to", ['Order', 'Date', 'Revenue', 'Cost of goods', 'Courier fee', 'Commission', 'Profit', 'Note'], $rows, [count($rows) - 1]);
    }

    public static function productProfit(array $r, string $from, string $to): array
    {
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['product_name'], $row['quantity'], $row['revenue'], $row['cost'], $row['profit'], $row['margin'].'%', $row['items_missing_cost'] ? 'Missing cost' : ''];
        }
        $rows[] = ['Total', null, $r['total_revenue'], $r['total_cost'], $r['total_profit'], null, null];

        return self::table('Profit per product', "$from to $to", ['Product', 'Units', 'Sales', 'Cost', 'Profit', 'Margin', 'Note'], $rows, [count($rows) - 1]);
    }

    private static function table(string $title, string $subtitle, array $headings, array $rows, array $bold): array
    {
        return compact('title', 'subtitle', 'headings', 'rows') + ['bold_rows' => $bold];
    }
}
