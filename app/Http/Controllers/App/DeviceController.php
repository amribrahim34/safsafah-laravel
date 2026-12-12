<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\Device\RegisterDeviceRequest;
use App\Http\Requests\App\Device\RemoveDeviceRequest;
use App\Models\User;
use App\Services\Push\DeviceRegistrationService;
use Illuminate\Http\JsonResponse;

/**
 * Push notification devices. Public: a signed-out app registers too (guests topic); when the
 * request carries the customer's bearer token, the device is linked to that customer.
 */
class DeviceController extends Controller
{
    public function __construct(private readonly DeviceRegistrationService $devices) {}

    public function store(RegisterDeviceRequest $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $device = $this->devices->register($request->validated(), $user instanceof User ? $user : null);

        return response()->json([
            'data' => [
                'id' => $device->id,
                'signed_in' => $device->user_id !== null,
                'locale' => $device->locale,
            ],
        ]);
    }

    public function destroy(RemoveDeviceRequest $request): JsonResponse
    {
        $this->devices->remove($request->validated('token'));

        return response()->json(null, 204);
    }
}
