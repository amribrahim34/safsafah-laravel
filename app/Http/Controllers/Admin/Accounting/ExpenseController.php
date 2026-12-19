<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Admin\Accounting\StoreExpenseRequest;
use App\Http\Resources\Admin\Accounting\ExpenseResource;
use App\Models\Expense;
use App\Services\Admin\Accounting\ExpenseService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $service)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search'     => 'nullable|string|max:100',
            'account_id' => 'nullable|integer',
            'from'       => 'nullable|date',
            'to'         => 'nullable|date',
            'status'     => 'nullable|in:active,voided',
            'per_page'   => 'nullable|integer|min:1|max:100',
        ]);

        return ExpenseResource::collection($this->service->paginate($filters, $filters['per_page'] ?? 20));
    }

    public function show(Expense $expense)
    {
        return new ExpenseResource($expense->load(['account', 'paidFrom', 'journalEntry']));
    }

    public function store(StoreExpenseRequest $request)
    {
        $data = $request->validated();
        $data['amount'] = Money::toPiastres($data['amount']);

        $expense = $this->service->create($data, $request->file('attachment'), $request->user()->id);

        return (new ExpenseResource($expense))->response()->setStatusCode(201);
    }

    /** Reverses the expense's entry. The record stays, marked void. */
    public function void(ReverseJournalEntryRequest $request, Expense $expense)
    {
        return new ExpenseResource($this->service->void($expense, $request->input('date'), $request->user()->id));
    }

    /** Receipts are private, so they are streamed to signed-in accounting admins only. */
    public function attachment(Expense $expense)
    {
        abort_unless($expense->attachment_path && Storage::disk('local')->exists($expense->attachment_path), 404);

        return Storage::disk('local')->download($expense->attachment_path);
    }
}
