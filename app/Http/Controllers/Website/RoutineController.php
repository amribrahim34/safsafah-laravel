<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\RoutineIndexRequest;
use App\Http\Resources\Website\RoutineDetailResource;
use App\Http\Resources\Website\RoutineResource;
use App\Services\Website\RoutineService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoutineController extends Controller
{
    public function __construct(private RoutineService $routineService) {}

    public function index(RoutineIndexRequest $request): AnonymousResourceCollection
    {
        return RoutineResource::collection($this->routineService->list($request->validated()));
    }

    public function show(string $slug): RoutineDetailResource
    {
        return new RoutineDetailResource($this->routineService->findBySlug($slug));
    }
}
