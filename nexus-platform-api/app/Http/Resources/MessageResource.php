<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $recipientParticipant = $this->conversation?->participants
            ?->first(fn ($participant): bool => $participant->user_id !== $this->sender_id);

        $isRead = $recipientParticipant?->last_read_at !== null
            && $this->created_at !== null
            && $recipientParticipant->last_read_at->greaterThanOrEqualTo($this->created_at);

        return [
            'id' => $this->public_id,
            'conversationId' => $this->conversation?->public_id,
            'body' => $this->body,
            'senderId' => $this->sender?->public_id,
            'sender' => $this->sender === null ? null : new UserResource($this->sender),
            // Whether the *other* participant has read this message.
            'isRead' => (bool) $isRead,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
