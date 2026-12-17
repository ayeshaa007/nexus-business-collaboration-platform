<?php

namespace App\Http\Resources;

use App\Enums\CollaborationRequestStatus;
use App\Models\CollaborationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CollaborationRequest
 */
class CollaborationRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isPending = $this->status === CollaborationRequestStatus::Pending;

        return [
            'id' => $this->public_id,
            'message' => $this->message,
            'status' => $this->status->value,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'respondedAt' => $this->responded_at?->toIso8601String(),
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'statusChangedAt' => ($this->responded_at ?? $this->cancelled_at)?->toIso8601String(),
            'canRespond' => $viewer !== null && $isPending && $viewer->id === $this->recipient_id,
            'canCancel' => $viewer !== null && $isPending && $viewer->id === $this->sender_id,
            'sender' => new UserResource($this->sender),
            'recipient' => new UserResource($this->recipient),
        ];
    }
}
