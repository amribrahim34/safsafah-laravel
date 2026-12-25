<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Services\Website\PointsSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PointsController extends Controller
{
    public function __construct(private PointsSummaryService $summary)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->summary->summary($request->user(), withBoxes: true)]);
    }
}
