<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        $viewerParticipant = $this->participants->firstWhere('user_id', $viewer?->id);
        $counterpartParticipant = $this->participants->first(
            fn ($participant): bool => $participant->user_id !== $viewer?->id,
        );

        // Reuse the already-loaded conversation so message read state resolves
        // without an extra query per preview.
        $lastMessage = $this->lastMessage;
        if ($lastMessage !== null) {
            $lastMessage->setRelation('conversation', $this->resource);
        }

        $participants = $this->participants
            ->map(fn ($participant) => $participant->user)
            ->filter()
            ->values();

        $counterpartUser = $counterpartParticipant?->user;

        return [
            'id' => $this->public_id,
            'type' => $this->type,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
            'lastMessageAt' => $this->last_message_at?->toIso8601String(),
            'lastMessage' => $lastMessage === null ? null : new MessageResource($lastMessage),
            'counterpart' => $counterpartUser === null ? null : new UserResource($counterpartUser),
            'participants' => UserResource::collection($participants)->resolve(),
            'unreadCount' => (int) ($this->unread_count ?? 0),
            'lastReadAt' => $viewerParticipant?->last_read_at?->toIso8601String(),
            'counterpartLastReadAt' => $counterpartParticipant?->last_read_at?->toIso8601String(),
        ];
    }
}
