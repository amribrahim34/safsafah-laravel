<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StoreOpeningBalancesRequest;
use App\Http\Resources\Admin\Accounting\JournalEntryResource;
use App\Services\Admin\Accounting\OpeningBalanceService;
use App\Support\Money;

class OpeningBalanceController extends Controller
{
    public function __construct(private readonly OpeningBalanceService $service)
    {
    }

    /** The opening-balance entry currently in force, or null. */
    public function show()
    {
        $entry = $this->service->current();

        return response()->json(['data' => $entry ? (new JournalEntryResource($entry))->resolve() : null]);
    }

    public function store(StoreOpeningBalancesRequest $request)
    {
        $balances = array_map(fn (array $row) => [
            'account_id' => (int) $row['account_id'],
            'balance'    => Money::toPiastres($row['balance']),
        ], $request->validated('balances'));

        $entry = $this->service->post($request->validated('date'), $balances, $request->user()->id);

        return (new JournalEntryResource($entry->load('lines.account')))->response()->setStatusCode(201);
    }
}
