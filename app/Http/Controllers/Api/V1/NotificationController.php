<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\NotificationIndexRequest;
use App\Http\Resources\UserNotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use RespondsWithPagination;

    public function index(NotificationIndexRequest $request): JsonResponse
    {
        $query = $request->user()
            ->userNotifications()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $paginator = $query->paginate($request->integer('per_page', 20));

        return ApiResponse::success(
            UserNotificationResource::collection($paginator->getCollection())->resolve(),
            'Notifications retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $notificationModel = $this->findOwnedNotification($request, $notification);

        if ($notificationModel->read_at === null) {
            $notificationModel->forceFill(['read_at' => now()])->save();
        }

        return ApiResponse::success(
            new UserNotificationResource($notificationModel->load('actor')),
            'Notification marked as read.',
        );
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = $request->user()
            ->userNotifications()
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success(
            ['updated' => $updated],
            'All notifications marked as read.',
        );
    }

    private function findOwnedNotification(Request $request, string $publicId): UserNotification
    {
        return $request->user()
            ->userNotifications()
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
