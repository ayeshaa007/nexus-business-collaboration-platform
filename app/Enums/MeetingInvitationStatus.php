<?php

namespace App\Enums;

enum MeetingInvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Accepted => 'Accepted',
            self::Declined => 'Declined',
        };
    }

    /**
     * Invitations are final once a participant has accepted or declined.
     */
    public function canRespond(): bool
    {
        return $this === self::Pending;
    }
}
