<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminNotificationResource;
use App\Models\AdminNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in admin's own dashboard notifications. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $notifications = $this->mine($request)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->latest('id')
            ->paginate(max(1, min((int) $request->input('per_page', 20), 100)));

        return AdminNotificationResource::collection($notifications)
            ->additional(['unread_count' => $this->unreadCount($request)]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $notification = $this->mine($request)->findOrFail($id);
        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['unread_count' => $this->unreadCount($request)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    private function mine(Request $request)
    {
        return AdminNotification::query()->where('admin_id', $request->user()->id);
    }

    private function unreadCount(Request $request): int
    {
        return $this->mine($request)->whereNull('read_at')->count();
    }
}
