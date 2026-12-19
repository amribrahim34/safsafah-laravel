<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Admin\Accounting\OverviewService;

class OverviewController extends Controller
{
    public function __invoke(OverviewService $overview)
    {
        return response()->json(['data' => $overview->build()]);
    }
}
