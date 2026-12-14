<?php

namespace App\Enums;

enum MeetingActivityAction: string
{
    case Created = 'created';
    case ParticipantInvited = 'participant_invited';
    case ParticipantRemoved = 'participant_removed';
    case InvitationAccepted = 'invitation_accepted';
    case InvitationDeclined = 'invitation_declined';
    case Rescheduled = 'rescheduled';
    case DetailsUpdated = 'details_updated';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case RoomStarted = 'room_started';
    case RoomJoined = 'room_joined';
    case RoomLeft = 'room_left';
    case RoomEnded = 'room_ended';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Meeting created',
            self::ParticipantInvited => 'Participant invited',
            self::ParticipantRemoved => 'Participant removed',
            self::InvitationAccepted => 'Invitation accepted',
            self::InvitationDeclined => 'Invitation declined',
            self::Rescheduled => 'Meeting rescheduled',
            self::DetailsUpdated => 'Meeting details updated',
            self::Cancelled => 'Meeting cancelled',
            self::Completed => 'Meeting completed',
            self::RoomStarted => 'Meeting room started',
            self::RoomJoined => 'Participant joined the room',
            self::RoomLeft => 'Participant left the room',
            self::RoomEnded => 'Meeting room ended',
        };
    }
}
