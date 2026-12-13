<?php

namespace App\Services;

use App\Enums\MeetingInvitationStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Models\UserNotification;

class MeetingNotificationService
{
    public function invited(Meeting $meeting, User $recipient, User $actor): void
    {
        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'meeting_invited',
            title: 'New meeting invitation',
            message: "{$actor->name} invited you to \"{$meeting->title}\".",
            meeting: $meeting,
            event: 'invited',
        );
    }

    public function invitationResponded(
        Meeting $meeting,
        User $recipient,
        User $participant,
        MeetingInvitationStatus $status,
    ): void {
        $accepted = $status === MeetingInvitationStatus::Accepted;

        $this->create(
            recipient: $recipient,
            actor: $participant,
            type: $accepted ? 'meeting_invitation_accepted' : 'meeting_invitation_declined',
            title: $accepted ? 'Meeting invitation accepted' : 'Meeting invitation declined',
            message: $accepted
                ? "{$participant->name} accepted your invitation to \"{$meeting->title}\"."
                : "{$participant->name} declined your invitation to \"{$meeting->title}\".",
            meeting: $meeting,
            event: 'invitation:'.$status->value,
        );
    }

    public function rescheduled(Meeting $meeting, User $recipient, User $actor): void
    {
        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'meeting_rescheduled',
            title: 'Meeting rescheduled',
            message: "{$actor->name} rescheduled \"{$meeting->title}\".",
            meeting: $meeting,
            event: 'rescheduled:'.$meeting->starts_at?->toIso8601String(),
        );
    }

    public function cancelled(Meeting $meeting, User $recipient, User $actor): void
    {
        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'meeting_cancelled',
            title: 'Meeting cancelled',
            message: "{$actor->name} cancelled \"{$meeting->title}\".",
            meeting: $meeting,
            event: 'cancelled',
        );
    }

    public function completed(Meeting $meeting, User $recipient, User $actor): void
    {
        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'meeting_completed',
            title: 'Meeting completed',
            message: "{$actor->name} marked \"{$meeting->title}\" as completed.",
            meeting: $meeting,
            event: 'completed',
        );
    }

    public function reminder(Meeting $meeting, User $recipient): bool
    {
        return $this->create(
            recipient: $recipient,
            actor: null,
            type: 'meeting_reminder',
            title: 'Meeting reminder',
            message: "\"{$meeting->title}\" starts soon.",
            meeting: $meeting,
            event: 'reminder:'.$meeting->starts_at?->toIso8601String(),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(
        User $recipient,
        ?User $actor,
        string $type,
        string $title,
        string $message,
        Meeting $meeting,
        string $event,
        array $data = [],
    ): bool {
        $dedupeKey = "meeting:{$meeting->public_id}:{$event}:{$recipient->id}";

        $notification = UserNotification::query()->firstOrCreate(
            [
                'user_id' => $recipient->id,
                'dedupe_key' => $dedupeKey,
            ],
            [
                'actor_id' => $actor?->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => array_merge([
                    'meetingId' => $meeting->public_id,
                    'meetingTitle' => $meeting->title,
                    'startsAt' => $meeting->starts_at?->toIso8601String(),
                    'endsAt' => $meeting->ends_at?->toIso8601String(),
                    'timezone' => $meeting->timezone,
                    'meetingStatus' => $meeting->status->value,
                    'actorId' => $actor?->public_id,
                    'actorRole' => $actor?->role->value,
                ], $data),
            ],
        );

        return $notification->wasRecentlyCreated;
    }
}
