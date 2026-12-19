<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReopenPeriodRequest;
use App\Services\Admin\Accounting\PeriodService;
use App\Services\Admin\Accounting\ReconciliationService;
use App\Support\Money;
use Illuminate\Http\Request;

class PeriodController extends Controller
{
    public function __construct(private readonly PeriodService $service, private readonly ReconciliationService $reconciliation)
    {
    }

    public function index()
    {
        return response()->json(['data' => $this->service->recent()]);
    }

    public function checklist(int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $checklist = $this->service->checklist($year, $month);
        // Amounts are piastres inside; the API speaks pounds like every other figure.
        $checklist['checks'] = array_map(fn (array $c) => isset($c['amount']) ? array_merge($c, ['amount' => Money::toPounds((int) $c['amount'])]) : $c, $checklist['checks']);

        return response()->json(['data' => $checklist]);
    }

    public function close(Request $request, int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $period = $this->service->close($year, $month, $request->user()->id, $request->boolean('acknowledge_warnings'));

        return response()->json(['data' => [
            'year' => $period->year, 'month' => $period->month, 'status' => $period->status->value,
            'closed_at' => $period->closed_at?->toIso8601String(),
            // Stored in piastres, shown in pounds like every other figure.
            'snapshot' => collect($period->snapshot)->map(fn ($v, $k) => $k === 'balances' ? collect($v)->map(fn ($b) => Money::toPounds((int) $b))->all() : (str_starts_with($k, 'total_') || $k === 'net_profit' ? Money::toPounds((int) $v) : $v))->all(),
        ]]);
    }

    public function reconciliation(int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        return response()->json(['data' => collect($this->reconciliation->forMonth($year, $month))->map(fn ($r) => array_merge($r, [
            'ledger_balance'    => Money::toPounds($r['ledger_balance']),
            'statement_balance' => $r['statement_balance'] === null ? null : Money::toPounds($r['statement_balance']),
            'difference'        => $r['difference'] === null ? null : Money::toPounds($r['difference']),
        ]))->all()]);
    }

    public function saveReconciliation(Request $request, int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $data = $request->validate([
            'items'                     => 'required|array|min:1',
            'items.*.account_id'        => 'required|integer|exists:accounts,id',
            'items.*.statement_balance' => 'required|numeric',
            'items.*.note'              => 'nullable|string|max:255',
        ]);

        $this->reconciliation->save($year, $month, collect($data['items'])->map(fn ($i) => [
            'account_id'        => (int) $i['account_id'],
            'statement_balance' => Money::toPiastres($i['statement_balance']),
            'note'              => $i['note'] ?? null,
        ])->all(), $request->user()->id);

        return $this->reconciliation($year, $month);
    }

    public function reopen(ReopenPeriodRequest $request, int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $period = $this->service->reopen($year, $month, $request->user()->id, $request->validated('note'));

        return response()->json(['data' => [
            'year' => $period->year, 'month' => $period->month, 'status' => $period->status->value,
        ]]);
    }
}
