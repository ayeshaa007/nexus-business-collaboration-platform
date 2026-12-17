<?php

namespace App\Http\Resources;

use App\Models\MeetingRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingRoom
 */
class MeetingRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $sessions = $this->relationLoaded('sessions')
            ? $this->sessions
            : $this->sessions()->with('user')->get();

        $sessions = $sessions
            ->filter(fn ($session): bool => $session->left_at === null && ! $session->isExpired())
            ->values();

        return [
            'id' => $this->public_id,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'meetingId' => $this->meeting?->public_id,
            'meetingTitle' => $this->meeting?->title,
            'startedAt' => $this->started_at?->toIso8601String(),
            'endedAt' => $this->ended_at?->toIso8601String(),
            'startedBy' => $this->startedBy === null
                ? null
                : new UserResource($this->startedBy),
            'endedBy' => $this->endedBy === null
                ? null
                : new UserResource($this->endedBy),
            'participants' => MeetingRoomParticipantResource::collection($sessions)
                ->resolve(),
        ];
    }
}
