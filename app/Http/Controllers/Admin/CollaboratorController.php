<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttachCollaboratorPromoCodesRequest;
use App\Http\Requests\Admin\GetCollaboratorsRequest;
use App\Http\Requests\Admin\StoreCollaboratorPayoutRequest;
use App\Http\Requests\Admin\StoreCollaboratorRequest;
use App\Http\Requests\Admin\UpdateCollaboratorRequest;
use App\Http\Requests\Website\Collaborator\CollaboratorListRequest;
use App\Http\Resources\Admin\CollaboratorCommissionResource;
use App\Http\Resources\Admin\CollaboratorPayoutResource;
use App\Http\Resources\Admin\CollaboratorResource;
use App\Services\Admin\CollaboratorService;
use App\Services\Collaborators\CollaboratorStatsService;

class CollaboratorController extends Controller
{
    public function __construct(
        protected CollaboratorService $service,
        protected CollaboratorStatsService $stats,
    ) {
    }

    public function index(GetCollaboratorsRequest $request)
    {
        return CollaboratorResource::collection(
            $this->service->getAllCollaboratorsPaginated($request->search, $request->status)
        );
    }

    public function store(StoreCollaboratorRequest $request)
    {
        return (new CollaboratorResource($this->service->createCollaborator($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(CollaboratorListRequest $request, string $id)
    {
        $collaborator = $this->service->getCollaborator($id);

        return (new CollaboratorResource($collaborator))->additional([
            'stats' => $this->stats->summary($collaborator, $request->validated('month')),
        ]);
    }

    public function update(UpdateCollaboratorRequest $request, string $id)
    {
        return new CollaboratorResource($this->service->updateCollaborator($id, $request->validated()));
    }

    public function destroy(string $id)
    {
        $this->service->deleteCollaborator($id);

        return response()->noContent();
    }

    public function attachPromoCodes(AttachCollaboratorPromoCodesRequest $request, string $id)
    {
        return new CollaboratorResource($this->service->attachPromoCodes($id, $request->validated('promo_code_ids')));
    }

    public function detachPromoCode(string $id, string $promoCodeId)
    {
        return new CollaboratorResource($this->service->detachPromoCode($id, $promoCodeId));
    }

    public function commissions(CollaboratorListRequest $request, string $id)
    {
        return CollaboratorCommissionResource::collection(
            $this->service->getCommissions(
                $id,
                $request->validated('status'),
                $request->validated('month'),
                $request->boolean('delivered'),
                $request->validated('size') ?? 15,
            )
        );
    }

    public function payouts(string $id)
    {
        return CollaboratorPayoutResource::collection($this->service->getPayouts($id));
    }

    public function storePayout(StoreCollaboratorPayoutRequest $request, string $id)
    {
        $payout = $this->service->createPayout($id, $request->validated(), $request->user()?->id);

        return (new CollaboratorPayoutResource($payout))->response()->setStatusCode(201);
    }
}
