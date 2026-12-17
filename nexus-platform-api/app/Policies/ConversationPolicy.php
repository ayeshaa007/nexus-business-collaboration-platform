<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $viewer, Conversation $conversation): bool
    {
        return $conversation->hasParticipant($viewer);
    }

    public function sendMessage(User $viewer, Conversation $conversation): bool
    {
        return $conversation->hasParticipant($viewer);
    }

    public function markRead(User $viewer, Conversation $conversation): bool
    {
        return $conversation->hasParticipant($viewer);
    }
}
