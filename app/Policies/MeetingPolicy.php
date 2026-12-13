<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function view(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isParticipant($viewer);
    }

    public function create(User $viewer): bool
    {
        return $viewer->hasRole(UserRole::Entrepreneur, UserRole::Investor);
    }

    public function update(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer) && $meeting->isScheduled();
    }

    public function cancel(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer) && $meeting->isScheduled();
    }

    public function complete(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer) && $meeting->isScheduled();
    }

    public function respondInvitation(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isScheduled() && $meeting->isInvited($viewer);
    }

    public function viewActivity(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isParticipant($viewer);
    }

    public function viewParticipants(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isParticipant($viewer);
    }

    public function addParticipant(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer) && $meeting->isScheduled();
    }

    public function removeParticipant(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer) && $meeting->isScheduled();
    }
}
