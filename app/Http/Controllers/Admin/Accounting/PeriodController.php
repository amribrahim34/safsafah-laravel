<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReopenPeriodRequest;
use App\Services\Admin\Accounting\PeriodService;
use App\Support\Money;
use Illuminate\Http\Request;

class PeriodController extends Controller
{
    public function __construct(private readonly PeriodService $service)
    {
    }

    public function index()
    {
        return response()->json(['data' => $this->service->recent()]);
    }

    public function checklist(int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        return response()->json(['data' => $this->service->checklist($year, $month)]);
    }

    public function close(Request $request, int $year, int $month)
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $period = $this->service->close($year, $month, $request->user()->id);

        return response()->json(['data' => [
            'year' => $period->year, 'month' => $period->month, 'status' => $period->status->value,
            'closed_at' => $period->closed_at?->toIso8601String(),
            // Stored in piastres, shown in pounds like every other figure.
            'snapshot' => collect($period->snapshot)->map(fn ($v, $k) => str_starts_with($k, 'total_') || $k === 'net_profit' ? Money::toPounds((int) $v) : $v)->all(),
        ]]);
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
