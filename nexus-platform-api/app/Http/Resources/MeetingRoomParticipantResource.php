<?php

namespace App\Http\Resources;

use App\Models\MeetingRoomSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingRoomSession
 */
class MeetingRoomParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'sessionId' => $this->public_id,
            'user' => $this->user === null ? null : new UserResource($this->user),
            'joinedAt' => $this->joined_at?->toIso8601String(),
            'lastSeenAt' => $this->last_seen_at?->toIso8601String(),
            'leftAt' => $this->left_at?->toIso8601String(),
        ];
    }
}
