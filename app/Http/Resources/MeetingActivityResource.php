<?php

namespace App\Http\Resources;

use App\Models\MeetingActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingActivity
 */
class MeetingActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'action' => $this->action->value,
            'actionLabel' => $this->action->label(),
            'actor' => $this->actor === null ? null : new UserResource($this->actor),
            'oldValues' => $this->old_values ?? [],
            'newValues' => $this->new_values ?? [],
            'metadata' => $this->metadata ?? [],
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
