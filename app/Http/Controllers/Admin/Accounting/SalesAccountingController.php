<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReportRequest;
use App\Models\Account;
use App\Services\Admin\Accounting\AccountingSettings;
use App\Services\Admin\Accounting\ReportPresenter;
use App\Services\Admin\Accounting\SalesBackfillService;
use App\Services\Admin\Accounting\SalesProfitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Profit of completed orders, the automatic-posting settings, and the tools to catch up on history. */
class SalesAccountingController extends Controller
{
    public function __construct(
        private readonly SalesProfitService $profit,
        private readonly SalesBackfillService $backfill,
        private readonly AccountingSettings $settings,
    ) {
    }

    public function summary(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => ReportPresenter::pounds($this->profit->summary($request->from(), $request->to()))]);
    }

    public function orders(Request $request): JsonResponse
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'search' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1']);

        $result = $this->profit->orders(
            $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString(),
            $request->date('to')?->toDateString() ?? now()->toDateString(),
            $request->input('search'),
            $request->boolean('only_missing'),
            (int) $request->input('page', 1),
        );

        return response()->json(['data' => ReportPresenter::pounds(['rows' => $result['rows']])['rows'], 'meta' => $result['meta']]);
    }

    public function products(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => ReportPresenter::pounds($this->profit->products($request->from(), $request->to()))]);
    }

    public function settleCosts(): JsonResponse
    {
        return response()->json(['data' => $this->backfill->settlePending(), 'message' => __('messages.accounting_costs_settled')]);
    }

    public function runBackfill(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => 'required|date', 'dry_run' => 'nullable|boolean']);

        return response()->json(['data' => $this->backfill->run($data['from'], (bool) ($data['dry_run'] ?? false))]);
    }

    public function showSettings(): JsonResponse
    {
        return response()->json(['data' => $this->settings->all()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sales_posting_from'        => 'nullable|date',
            'online_payment_account_id' => 'nullable|integer',
            'payout_account_id'         => 'nullable|integer',
        ]);

        foreach (['online_payment_account_id', 'payout_account_id'] as $key) {
            if (! empty($data[$key]) && ! Account::query()->where('is_active', true)->where('is_cash', true)->whereKey($data[$key])->exists()) {
                return response()->json(['message' => __('messages.accounting_paid_from_invalid'), 'errors' => [$key => [__('messages.accounting_paid_from_invalid')]]], 422);
            }
        }

        if (array_key_exists('sales_posting_from', $data)) {
            $this->settings->set(AccountingSettings::SALES_POSTING_FROM, $data['sales_posting_from'] ? \Carbon\Carbon::parse($data['sales_posting_from'])->toDateString() : null);
        }
        if (array_key_exists('online_payment_account_id', $data)) {
            $this->settings->set(AccountingSettings::ONLINE_ACCOUNT, $data['online_payment_account_id'] ? (string) $data['online_payment_account_id'] : null);
        }
        if (array_key_exists('payout_account_id', $data)) {
            $this->settings->set(AccountingSettings::PAYOUT_ACCOUNT, $data['payout_account_id'] ? (string) $data['payout_account_id'] : null);
        }

        return response()->json(['data' => $this->settings->all()]);
    }
}
