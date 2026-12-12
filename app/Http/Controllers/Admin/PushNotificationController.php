<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Push\EstimatePushAudienceRequest;
use App\Http\Requests\Admin\Push\SendPushNotificationRequest;
use App\Http\Resources\Admin\PushNotificationResource;
use App\Models\Admin;
use App\Models\DeviceToken;
use App\Models\DeviceTokenTopic;
use App\Models\PushNotification;
use App\Services\Push\FcmClient;
use App\Services\Push\PushSender;
use App\Services\Push\PushTopics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushNotificationController extends Controller
{
    public function __construct(private readonly PushSender $sender) {}

    /** Topics with how many devices are in each, plus overall numbers for the send page. */
    public function topics(FcmClient $fcm): JsonResponse
    {
        $counts = DeviceTokenTopic::query()
            ->selectRaw('topic, count(*) as devices')
            ->groupBy('topic')
            ->pluck('devices', 'topic');

        $topics = collect(PushTopics::catalog())->map(fn (array $t, string $key) => $t + [
            'key' => $key,
            'devices' => (int) ($counts[$key] ?? 0),
        ])->values();

        return response()->json([
            'data' => $topics,
            'meta' => [
                'configured' => $fcm->isConfigured(),
                'devices' => DeviceToken::count(),
                'signed_in_devices' => DeviceToken::whereNotNull('user_id')->count(),
            ],
        ]);
    }

    public function estimate(EstimatePushAudienceRequest $request): JsonResponse
    {
        return response()->json(['data' => ['devices' => $this->sender->estimate($request->validated())]]);
    }

    public function index(Request $request)
    {
        $logs = PushNotification::query()
            ->with(['user:id,name,mobile', 'admin:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest('id')
            ->paginate(min((int) $request->input('per_page', 15), 100));

        return PushNotificationResource::collection($logs);
    }

    public function store(SendPushNotificationRequest $request)
    {
        $admin = $request->user();
        $log = $this->sender->send(
            $request->safe()->except('image'),
            $admin instanceof Admin ? $admin : null,
            $request->file('image'),
        );

        // 201 even when FCM refused it: the log row exists, its status and error say what happened.
        return (new PushNotificationResource($log->load(['user:id,name,mobile', 'admin:id,name'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(PushNotification $pushNotification)
    {
        return new PushNotificationResource($pushNotification->load(['user:id,name,mobile', 'admin:id,name']));
    }
}
