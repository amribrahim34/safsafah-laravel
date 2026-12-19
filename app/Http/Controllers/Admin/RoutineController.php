<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GetRoutinesRequest;
use App\Http\Requests\Admin\StoreRoutineRequest;
use App\Http\Requests\Admin\UpdateRoutineRequest;
use App\Http\Resources\Admin\RoutineResource;
use App\Services\Admin\RoutineService;
use App\Support\CareTarget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class RoutineController extends Controller
{
    public function __construct(private RoutineService $routineService) {}

    public function index(GetRoutinesRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        return RoutineResource::collection($this->routineService->getAllRoutinesPaginated(
            $validated['search'] ?? null,
            array_key_exists('is_active', $validated) ? $validated['is_active'] : null,
            (int) ($validated['limit'] ?? 10),
            $validated['target'] ?? null
        ));
    }

    /** All routines for a dropdown (unpaginated). */
    public function select(Request $request): AnonymousResourceCollection
    {
        $target = in_array($request->query('target'), CareTarget::ATTRIBUTE_TARGETS, true)
            ? $request->query('target')
            : null;

        return RoutineResource::collection($this->routineService->getAllRoutinesForSelect($target));
    }

    public function store(StoreRoutineRequest $request): JsonResponse
    {
        $routine = $this->routineService->createRoutine($request->validated());

        return (new RoutineResource($routine))->response()->setStatusCode(201);
    }

    public function show(string $id): RoutineResource
    {
        return new RoutineResource($this->routineService->getRoutineById($id));
    }

    public function update(UpdateRoutineRequest $request, string $id): RoutineResource
    {
        return new RoutineResource($this->routineService->updateRoutine($id, $request->validated()));
    }

    public function destroy(string $id): Response
    {
        $this->routineService->deleteRoutine($id);

        return response()->noContent();
    }
}
