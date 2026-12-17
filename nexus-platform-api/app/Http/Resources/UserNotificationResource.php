<?php

namespace App\Http\Resources;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserNotification
 */
class UserNotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'data' => $this->data ?? [],
            'readAt' => $this->read_at?->toIso8601String(),
            'isRead' => $this->isRead(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->public_id,
                'name' => $this->actor->name,
                'role' => $this->actor->role->value,
                'avatarUrl' => $this->actor->avatar_url,
            ],
        ];
    }
}
