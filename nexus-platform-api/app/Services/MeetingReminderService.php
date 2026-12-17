<?php

namespace App\Services;

use App\Enums\MeetingInvitationStatus;
use App\Models\Meeting;

class MeetingReminderService
{
    public function __construct(
        private readonly MeetingNotificationService $notifications,
    ) {}

    /**
     * Send a reminder to the organizer and every participant who accepted.
     */
    public function send(Meeting $meeting): int
    {
        $meeting->loadMissing(['organizer', 'participants.user']);

        $recipients = collect();

        if ($meeting->organizer !== null) {
            $recipients->push($meeting->organizer);
        }

        foreach ($meeting->participants as $participant) {
            if ($participant->invitation_status === MeetingInvitationStatus::Accepted && $participant->user !== null) {
                $recipients->push($participant->user);
            }
        }

        $recipients = $recipients->unique('id')->values();
        $sent = 0;

        foreach ($recipients as $recipient) {
            if ($this->notifications->reminder($meeting, $recipient)) {
                $sent++;
            }
        }

        return $sent;
    }
}
