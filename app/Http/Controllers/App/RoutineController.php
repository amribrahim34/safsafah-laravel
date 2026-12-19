<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\RoutineIndexRequest;
use App\Http\Resources\App\RoutineDetailResource;
use App\Http\Resources\App\RoutineResource;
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
