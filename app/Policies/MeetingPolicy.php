<?php

namespace App\Policies;

use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingType;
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

    public function startRoom(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer)
            && $meeting->isScheduled()
            && $meeting->meeting_type === MeetingType::Virtual;
    }

    /**
     * Invited users may only enter after accepting the invitation. The
     * organizer does not need an invitation row to enter their own room.
     */
    public function joinRoom(User $viewer, Meeting $meeting): bool
    {
        if (! $meeting->isScheduled() || $meeting->meeting_type !== MeetingType::Virtual) {
            return false;
        }

        if ($meeting->isOrganizer($viewer)) {
            return true;
        }

        $participant = $meeting->participantFor($viewer);

        return $participant !== null
            && $participant->invitation_status === MeetingInvitationStatus::Accepted;
    }

    public function endRoom(User $viewer, Meeting $meeting): bool
    {
        return $meeting->isOrganizer($viewer)
            && $meeting->isScheduled()
            && $meeting->meeting_type === MeetingType::Virtual;
    }
}
