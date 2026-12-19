<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Admin\Accounting\StoreJournalEntryRequest;
use App\Http\Resources\Admin\Accounting\JournalEntryResource;
use App\Services\Admin\Accounting\JournalEntryService;
use Illuminate\Http\Request;

class JournalEntryController extends Controller
{
    public function __construct(private readonly JournalEntryService $service)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search'     => 'nullable|string|max:100',
            'kind'       => 'nullable|string|max:30',
            'account_id' => 'nullable|integer',
            'from'       => 'nullable|date',
            'to'         => 'nullable|date',
            'per_page'   => 'nullable|integer|min:1|max:100',
        ]);

        return JournalEntryResource::collection($this->service->paginate($filters, $filters['per_page'] ?? 20));
    }

    public function show(string $id)
    {
        return new JournalEntryResource($this->service->find($id));
    }

    public function store(StoreJournalEntryRequest $request)
    {
        $entry = $this->service->createManual($request->validated(), $request->user()->id);

        return (new JournalEntryResource($entry))->response()->setStatusCode(201);
    }

    public function reverse(ReverseJournalEntryRequest $request, string $id)
    {
        $entry = $this->service->reverse($id, $request->input('date'), $request->input('memo'), $request->user()->id);

        return (new JournalEntryResource($entry))->response()->setStatusCode(201);
    }
}
