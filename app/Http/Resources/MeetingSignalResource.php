<?php

namespace App\Http\Resources;

use App\Models\MeetingSignal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingSignal
 */
class MeetingSignalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->room_sequence,
            'type' => $this->type->value,
            'senderId' => $this->sender?->public_id,
            'targetId' => $this->target?->public_id,
            'payload' => $this->payload ?? [],
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
