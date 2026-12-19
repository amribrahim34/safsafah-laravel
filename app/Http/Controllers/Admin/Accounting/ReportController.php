<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Exports\Accounting\TableExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReportRequest;
use App\Services\Admin\Accounting\CodService;
use App\Services\Admin\Accounting\InventoryService;
use App\Services\Admin\Accounting\PdfRenderer;
use App\Services\Admin\Accounting\PurchaseService;
use App\Services\Admin\Accounting\ReportPresenter;
use App\Services\Admin\Accounting\ReportService;
use App\Services\Admin\Accounting\ReportTables;
use App\Services\Admin\Accounting\SalesProfitService;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly PdfRenderer $pdf,
        private readonly PurchaseService $purchases,
        private readonly InventoryService $inventory,
        private readonly SalesProfitService $profit,
        private readonly CodService $cod,
    )
    {
    }

    public function trialBalance(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->reports->trialBalance($request->asOf()));

        return $this->respond($request, $report, ReportTables::trialBalance($report), 'trial-balance-'.$request->asOf());
    }

    public function profitAndLoss(ReportRequest $request)
    {
        $report = ReportPresenter::pounds(
            $this->reports->profitAndLoss($request->from(), $request->to(), $request->boolean('compare')),
        );

        return $this->respond($request, $report, ReportTables::profitAndLoss($report), "profit-and-loss-{$request->from()}-{$request->to()}");
    }

    public function balanceSheet(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->reports->balanceSheet($request->asOf()));

        return $this->respond($request, $report, ReportTables::balanceSheet($report), 'balance-sheet-'.$request->asOf());
    }

    public function generalLedger(ReportRequest $request)
    {
        $request->validate(['account_id' => 'required|integer']);

        $report = ReportPresenter::pounds($this->reports->generalLedger((int) $request->input('account_id'), $request->from(), $request->to()));

        return $this->respond($request, $report, ReportTables::generalLedger($report), "ledger-{$report['account']['code']}-{$request->from()}-{$request->to()}");
    }

    public function marketing(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->reports->marketing($request->from(), $request->to()));

        return $this->respond($request, $report, ReportTables::marketing($report), "marketing-{$request->from()}-{$request->to()}");
    }

    public function supplierPayables(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->purchases->payables());

        return $this->respond($request, $report, ReportTables::supplierPayables($report), 'supplier-payables-'.now()->toDateString());
    }

    public function inventoryValuation(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->inventory->summary());

        return $this->respond($request, $report, ReportTables::inventoryValuation($report), 'inventory-valuation-'.now()->toDateString());
    }

    public function codAgeing(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->cod->ageing($request->asOf()));

        return $this->respond($request, $report, ReportTables::codAgeing($report), 'cod-ageing-'.$request->asOf());
    }

    public function salesProfit(ReportRequest $request)
    {
        $orders = $this->profit->orders($request->from(), $request->to(), null, false, 1, PHP_INT_MAX);
        $report = ReportPresenter::pounds(['summary' => $this->profit->summary($request->from(), $request->to()), 'rows' => $orders['rows']]);

        return $this->respond($request, $report, ReportTables::salesProfit($report, $request->from(), $request->to()), "sales-profit-{$request->from()}-{$request->to()}");
    }

    public function productProfit(ReportRequest $request)
    {
        $report = ReportPresenter::pounds($this->profit->products($request->from(), $request->to()));

        return $this->respond($request, $report, ReportTables::productProfit($report, $request->from(), $request->to()), "product-profit-{$request->from()}-{$request->to()}");
    }

    private function respond(ReportRequest $request, array $report, array $table, string $filename)
    {
        return match ($request->outputFormat()) {
            'xlsx'  => Excel::download(new TableExport($table), $filename.'.xlsx'),
            'pdf'   => response($this->pdf->render($table), 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            ]),
            default => response()->json(['data' => $report]),
        };
    }
}
