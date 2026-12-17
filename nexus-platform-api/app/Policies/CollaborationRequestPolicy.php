<?php

namespace App\Policies;

use App\Enums\CollaborationRequestStatus;
use App\Models\CollaborationRequest;
use App\Models\User;

class CollaborationRequestPolicy
{
    public function view(User $viewer, CollaborationRequest $request): bool
    {
        return $viewer->id === $request->sender_id
            || $viewer->id === $request->recipient_id
            || $viewer->isAdmin();
    }

    public function respond(User $viewer, CollaborationRequest $request): bool
    {
        return $request->status === CollaborationRequestStatus::Pending
            && $viewer->id === $request->recipient_id;
    }

    public function cancel(User $viewer, CollaborationRequest $request): bool
    {
        return $request->status === CollaborationRequestStatus::Pending
            && $viewer->id === $request->sender_id;
    }
}
