<?php

namespace App\Http\Resources;

use App\Models\MeetingParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingParticipant
 */
class MeetingParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user' => $this->user === null ? null : new UserResource($this->user),
            'invitationStatus' => $this->invitation_status->value,
            'invitationStatusLabel' => $this->invitation_status->label(),
            'respondedAt' => $this->responded_at?->toIso8601String(),
        ];
    }
}
