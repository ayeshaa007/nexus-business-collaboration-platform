<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Deal;
use App\Models\User;

class DealPolicy
{
    public function view(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function create(User $viewer): bool
    {
        return $viewer->hasRole(UserRole::Entrepreneur, UserRole::Investor);
    }

    public function update(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    public function transition(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    public function viewActivity(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function viewDocuments(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function linkDocument(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    public function unlinkDocument(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }
}
