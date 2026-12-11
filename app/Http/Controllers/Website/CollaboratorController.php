<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\Collaborator\ApplyCollaboratorRequest;
use App\Http\Requests\Website\Collaborator\CollaboratorListRequest;
use App\Http\Requests\Website\Collaborator\UpdateCollaboratorProfileRequest;
use App\Http\Resources\Website\CollaboratorCommissionResource;
use App\Http\Resources\Website\CollaboratorPayoutResource;
use App\Http\Resources\Website\CollaboratorResource;
use App\Models\Collaborator;
use App\Services\Collaborators\CollaboratorStatsService;
use App\Services\Website\CollaboratorService;
use Illuminate\Http\Request;
use RuntimeException;

class CollaboratorController extends Controller
{
    public function __construct(
        protected CollaboratorService $service,
        protected CollaboratorStatsService $stats,
    ) {
    }

    /** The signed-in user's collaborator profile, or `data: null` when they have not applied. */
    public function show(CollaboratorListRequest $request)
    {
        $collaborator = $request->user()->collaborator?->load('promoCodes');

        if (! $collaborator) {
            return response()->json(['data' => null]);
        }

        return (new CollaboratorResource($collaborator))->additional([
            'stats' => $this->stats->summary($collaborator, $request->validated('month')),
        ]);
    }

    public function apply(ApplyCollaboratorRequest $request)
    {
        try {
            $collaborator = $this->service->apply($request->user(), $request->validated());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return (new CollaboratorResource($collaborator->load('promoCodes')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCollaboratorProfileRequest $request)
    {
        $collaborator = $this->requireCollaborator($request);

        return new CollaboratorResource(
            $this->service->updateProfile($collaborator, $request->validated())->load('promoCodes')
        );
    }

    public function commissions(CollaboratorListRequest $request)
    {
        $collaborator = $this->requireCollaborator($request);

        $commissions = $collaborator
            ->filteredCommissions(
                $request->validated('status'),
                $request->validated('month'),
                $request->boolean('delivered'),
            )
            ->with(['order', 'promoCode', 'payout'])
            ->latest('id')
            ->paginate($request->validated('size') ?? 10);

        return CollaboratorCommissionResource::collection($commissions);
    }

    public function payouts(Request $request)
    {
        $collaborator = $this->requireCollaborator($request);

        return CollaboratorPayoutResource::collection(
            $collaborator->payouts()->withCount('commissions')->latest('paid_at')->paginate(10)
        );
    }

    private function requireCollaborator(Request $request): Collaborator
    {
        return $request->user()->collaborator
            ?? abort(404, __('messages.collaborator_not_found'));
    }
}
