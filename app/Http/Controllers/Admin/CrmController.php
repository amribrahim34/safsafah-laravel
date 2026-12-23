<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmOutcomeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LogCrmOutcomeRequest;
use App\Http\Requests\Admin\StoreCrmContactRequest;
use App\Http\Requests\Admin\UpdateCrmFollowUpRequest;
use App\Http\Resources\Admin\CrmContactResource;
use App\Http\Resources\Admin\CrmFollowUpResource;
use App\Http\Resources\Admin\OrderResource;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Services\Crm\CrmFollowUpService;

class CrmController extends Controller
{
    public function __construct(private readonly CrmFollowUpService $followUps) {}

    /** GET /admin/crm/today */
    public function today()
    {
        return response()->json([
            'orders' => OrderResource::collection($this->followUps->ordersToHandle()),
            'follow_ups' => CrmFollowUpResource::collection($this->followUps->dueFollowUps()),
        ]);
    }

    public function storeContact(StoreCrmContactRequest $request)
    {
        $contact = $this->followUps->quickAdd($request->validated(), $request->user()->id);

        return (new CrmContactResource($contact))->response()->setStatusCode(201);
    }

    public function showContact(CrmContact $contact)
    {
        return new CrmContactResource($contact);
    }

    public function logOrder(LogCrmOutcomeRequest $request, Order $order)
    {
        return new OrderResource($this->followUps->logOrder(
            $order,
            CrmOutcomeEnum::from($request->validated('outcome')),
            $request->validated('note'),
            $request->validated('next_on'),
            $request->user()->id,
        ));
    }

    public function logFollowUp(LogCrmOutcomeRequest $request, CrmFollowUp $followUp)
    {
        $followUp = $this->followUps->logFollowUp(
            $followUp,
            CrmOutcomeEnum::from($request->validated('outcome')),
            $request->validated('note'),
            $request->validated('next_on'),
            $request->user()->id,
        );

        return new CrmFollowUpResource($followUp->load(['contact', 'order']));
    }

    public function updateFollowUp(UpdateCrmFollowUpRequest $request, CrmFollowUp $followUp)
    {
        $followUp->update(array_filter([
            'due_on' => $request->validated('due_on'),
            'done_at' => $request->boolean('done') ? now() : null,
        ]));

        return new CrmFollowUpResource($followUp->load(['contact', 'order']));
    }
}
