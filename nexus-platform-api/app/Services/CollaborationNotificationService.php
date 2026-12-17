<?php

namespace App\Services;

use App\Enums\CollaborationRequestStatus;
use App\Models\CollaborationRequest;
use App\Models\User;
use App\Models\UserNotification;

class CollaborationNotificationService
{
    public function requestReceived(CollaborationRequest $request): void
    {
        $request->loadMissing(['sender', 'recipient']);

        $this->create(
            recipient: $request->recipient,
            actor: $request->sender,
            type: 'collaboration_request_received',
            title: 'New collaboration request',
            message: "{$request->sender->name} sent you a collaboration request.",
            request: $request,
            status: CollaborationRequestStatus::Pending->value,
        );
    }

    public function statusChanged(CollaborationRequest $request, User $actor): void
    {
        $request->loadMissing(['sender', 'recipient']);

        $status = $request->status;
        $recipient = $status === CollaborationRequestStatus::Cancelled
            ? $request->recipient
            : $request->sender;

        $title = match ($status) {
            CollaborationRequestStatus::Accepted => 'Collaboration request accepted',
            CollaborationRequestStatus::Declined => 'Collaboration request declined',
            CollaborationRequestStatus::Cancelled => 'Collaboration request cancelled',
            default => 'Collaboration request updated',
        };

        $message = match ($status) {
            CollaborationRequestStatus::Accepted => "{$actor->name} accepted your collaboration request.",
            CollaborationRequestStatus::Declined => "{$actor->name} declined your collaboration request.",
            CollaborationRequestStatus::Cancelled => "{$actor->name} cancelled their collaboration request.",
            default => "{$actor->name} updated a collaboration request.",
        };

        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'collaboration_request_'.$status->value,
            title: $title,
            message: $message,
            request: $request,
            status: $status->value,
        );
    }

    private function create(
        User $recipient,
        User $actor,
        string $type,
        string $title,
        string $message,
        CollaborationRequest $request,
        string $status,
    ): void {
        $dedupeKey = "collaboration_request:{$request->public_id}:{$status}:{$recipient->id}";

        UserNotification::query()->firstOrCreate(
            [
                'user_id' => $recipient->id,
                'dedupe_key' => $dedupeKey,
            ],
            [
                'actor_id' => $actor->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => [
                    'collaborationRequestId' => $request->public_id,
                    'status' => $status,
                    'actorId' => $actor->public_id,
                    'actorRole' => $actor->role->value,
                ],
            ],
        );
    }
}
