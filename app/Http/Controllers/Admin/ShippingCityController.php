<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShippingException;
use App\Http\Controllers\Controller;
use App\Services\Shipping\ShippingManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingCityController extends Controller
{
    public function __construct(private readonly ShippingManager $shipping) {}

    /** City names from the first carrier that can list them. The admin can always type one instead. */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr((string) $request->query('search', ''), 0, 50);

        foreach ($this->shipping->all() as $provider) {
            if (! $provider->isConfigured()) {
                continue;
            }

            try {
                return response()->json(['data' => $provider->cities($search)]);
            } catch (ShippingException) {
                continue;
            }
        }

        return response()->json(['data' => []]);
    }
}
