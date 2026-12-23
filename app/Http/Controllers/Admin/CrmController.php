<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmOutcomeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetCrmContactsRequest;
use App\Http\Requests\Admin\StoreCrmOfferRequest;
use App\Http\Requests\Admin\UpdateCrmContactRequest;
use App\Http\Requests\Admin\LogCrmOutcomeRequest;
use App\Http\Requests\Admin\StoreCrmContactRequest;
use App\Http\Requests\Admin\UpdateCrmFollowUpRequest;
use App\Http\Resources\Admin\CrmContactResource;
use App\Http\Resources\Admin\CrmCustomerResource;
use App\Http\Resources\Admin\CrmFollowUpResource;
use App\Http\Resources\Admin\OrderResource;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Services\Crm\CrmCustomerService;
use App\Services\Crm\CrmFollowUpService;

class CrmController extends Controller
{
    public function __construct(
        private readonly CrmFollowUpService $followUps,
        private readonly CrmCustomerService $customers,
    ) {}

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

    public function contacts(GetCrmContactsRequest $request)
    {
        return CrmContactResource::collection(
            $this->customers->list($request->validated('search'), $request->validated('filter')),
        );
    }

    public function showContact(CrmContact $contact)
    {
        return new CrmCustomerResource($this->customers->history($contact));
    }

    public function updateContact(UpdateCrmContactRequest $request, CrmContact $contact)
    {
        return new CrmContactResource($this->customers->setOptedOut($contact, $request->boolean('opted_out')));
    }

    public function offerCodes()
    {
        return response()->json(['data' => $this->customers->offerCodes()]);
    }

    public function storeOffer(StoreCrmOfferRequest $request, CrmContact $contact)
    {
        $offer = $this->customers->logOffer(
            $contact,
            $request->validated('body'),
            $request->validated('promo_code_id'),
            $request->user()->id,
        );

        return response()->json(['data' => ['id' => $offer->id]], 201);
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
