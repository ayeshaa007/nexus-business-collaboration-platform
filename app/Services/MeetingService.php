<?php

namespace App\Services;

use App\Enums\MeetingActivityAction;
use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Enums\UserRole;
use App\Models\Deal;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\User;
use App\Support\MeetingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class MeetingService
{
    public function __construct(
        private readonly MeetingActivityService $activity,
        private readonly MeetingNotificationService $notifications,
        private readonly MeetingRoomService $rooms,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Meeting
    {
        return DB::transaction(function () use ($actor, $data): Meeting {
            if (! $actor->hasRole(UserRole::Entrepreneur, UserRole::Investor)) {
                throw ValidationException::withMessages([
                    'organizer' => 'Only entrepreneurs and investors can organize meetings.',
                ]);
            }

            $deal = $this->resolveDeal($data['dealId'] ?? null, $actor);
            $participants = $this->resolveParticipants($data['participantIds'], $actor, $deal);
            $type = MeetingType::from($data['meetingType']);
            $location = $this->nullableString($data['location'] ?? null);
            $this->assertLocation($type, $location);
            [$startsAt, $endsAt, $timezone] = $this->resolveSchedule($data);
            $this->assertInvitationLimits($actor, $participants);

            /** @var Meeting $meeting */
            $meeting = Meeting::query()->create([
                'organizer_id' => $actor->id,
                'deal_id' => $deal?->id,
                'title' => $data['title'],
                'description' => $this->nullableString($data['description'] ?? null),
                'agenda' => $this->nullableString($data['agenda'] ?? null),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'timezone' => $timezone,
                'status' => MeetingStatus::Scheduled,
                'meeting_type' => $type,
                'location' => $location,
            ]);

            foreach ($participants as $participant) {
                $meeting->participants()->create([
                    'user_id' => $participant->id,
                    'invitation_status' => MeetingInvitationStatus::Pending,
                ]);
            }

            $this->activity->log(
                $meeting,
                $actor,
                MeetingActivityAction::Created,
                [],
                [
                    'title' => $meeting->title,
                    'startsAt' => $meeting->starts_at?->toIso8601String(),
                    'endsAt' => $meeting->ends_at?->toIso8601String(),
                    'timezone' => $meeting->timezone,
                    'status' => $meeting->status->value,
                    'meetingType' => $meeting->meeting_type->value,
                    'dealId' => $deal?->public_id,
                ],
                ['participantIds' => $participants->pluck('public_id')->all()],
            );

            foreach ($participants as $participant) {
                $this->activity->log(
                    $meeting,
                    $actor,
                    MeetingActivityAction::ParticipantInvited,
                    [],
                    [],
                    ['userId' => $participant->public_id, 'name' => $participant->name],
                );

                $this->notifications->invited($meeting, $participant, $actor);
            }

            return $meeting;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Meeting $meeting, User $actor, array $data): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor, $data): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $dealProvided = array_key_exists('dealId', $data);
            $deal = null;

            if ($dealProvided) {
                $participants = $locked->participants()->with('user')->get()->pluck('user')->filter()->all();
                $deal = $this->resolveDeal($data['dealId'], $actor, $participants);
            }

            $type = array_key_exists('meetingType', $data)
                ? MeetingType::from($data['meetingType'])
                : $locked->meeting_type;
            $location = array_key_exists('location', $data)
                ? $this->nullableString($data['location'])
                : $locked->location;
            $this->assertLocation($type, $location);

            [$startsAt, $endsAt, $timezone] = $this->resolveSchedule($data, $locked);

            $oldValues = [];
            $newValues = [];
            $updates = [];

            if (array_key_exists('title', $data) && $data['title'] !== $locked->title) {
                $oldValues['title'] = $locked->title;
                $newValues['title'] = $data['title'];
                $updates['title'] = $data['title'];
            }

            $description = array_key_exists('description', $data)
                ? $this->nullableString($data['description'])
                : $locked->description;

            if ($description !== $locked->description) {
                $oldValues['description'] = $locked->description;
                $newValues['description'] = $description;
                $updates['description'] = $description;
            }

            $agenda = array_key_exists('agenda', $data)
                ? $this->nullableString($data['agenda'])
                : $locked->agenda;

            if ($agenda !== $locked->agenda) {
                $oldValues['agenda'] = $locked->agenda;
                $newValues['agenda'] = $agenda;
                $updates['agenda'] = $agenda;
            }

            if ($type !== $locked->meeting_type) {
                $oldValues['meetingType'] = $locked->meeting_type->value;
                $newValues['meetingType'] = $type->value;
                $updates['meeting_type'] = $type;
            }

            if ($location !== $locked->location) {
                $oldValues['location'] = $locked->location;
                $newValues['location'] = $location;
                $updates['location'] = $location;
            }

            if ($timezone !== $locked->timezone) {
                $oldValues['timezone'] = $locked->timezone;
                $newValues['timezone'] = $timezone;
                $updates['timezone'] = $timezone;
            }

            if (! $startsAt->equalTo($locked->starts_at)) {
                $oldValues['startsAt'] = $locked->starts_at?->toIso8601String();
                $newValues['startsAt'] = $startsAt->toIso8601String();
                $updates['starts_at'] = $startsAt;
            }

            if (! $endsAt->equalTo($locked->ends_at)) {
                $oldValues['endsAt'] = $locked->ends_at?->toIso8601String();
                $newValues['endsAt'] = $endsAt->toIso8601String();
                $updates['ends_at'] = $endsAt;
            }

            if ($dealProvided && $deal?->id !== $locked->deal_id) {
                $oldValues['dealId'] = $locked->deal?->public_id;
                $newValues['dealId'] = $deal?->public_id;
                $updates['deal_id'] = $deal?->id;
            }

            if ($updates === []) {
                return $locked;
            }

            $rescheduled = array_key_exists('starts_at', $updates) || array_key_exists('ends_at', $updates);

            $locked->fill($updates)->save();

            $this->activity->log(
                $locked,
                $actor,
                $rescheduled ? MeetingActivityAction::Rescheduled : MeetingActivityAction::DetailsUpdated,
                $oldValues,
                $newValues,
                ['changedFields' => array_keys($newValues)],
            );

            if ($rescheduled) {
                $this->notifyParticipants($locked, $actor, function (User $recipient) use ($locked, $actor): void {
                    $this->notifications->rescheduled($locked, $recipient, $actor);
                });
            }

            return $locked;
        });
    }

    public function cancel(Meeting $meeting, User $actor, ?string $reason = null): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor, $reason): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $locked->forceFill([
                'status' => MeetingStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $this->nullableString($reason),
            ])->save();

            $this->activity->log(
                $locked,
                $actor,
                MeetingActivityAction::Cancelled,
                [],
                ['status' => MeetingStatus::Cancelled->value],
                ['reason' => $locked->cancellation_reason],
            );

            $this->notifyParticipants($locked, $actor, function (User $recipient) use ($locked, $actor): void {
                $this->notifications->cancelled($locked, $recipient, $actor);
            });

            $this->rooms->forceEnd($locked, $actor, 'meeting_cancelled');

            return $locked;
        });
    }

    public function complete(Meeting $meeting, User $actor): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $locked->forceFill([
                'status' => MeetingStatus::Completed,
                'completed_at' => now(),
            ])->save();

            $this->activity->log(
                $locked,
                $actor,
                MeetingActivityAction::Completed,
                [],
                ['status' => MeetingStatus::Completed->value],
            );

            $this->notifyParticipants($locked, $actor, function (User $recipient) use ($locked, $actor): void {
                $this->notifications->completed($locked, $recipient, $actor);
            });

            $this->rooms->forceEnd($locked, $actor, 'meeting_completed');

            return $locked;
        });
    }

    public function respond(Meeting $meeting, User $actor, MeetingInvitationStatus $status): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor, $status): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $participant = $locked->participants()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if ($participant === null) {
                throw ValidationException::withMessages([
                    'invitation' => 'You do not have an invitation to this meeting.',
                ]);
            }

            $current = $participant->invitation_status;

            // Retries of the same response are idempotent and do not duplicate activity.
            if ($current === $status) {
                return $locked;
            }

            if (! $current->canRespond()) {
                throw ValidationException::withMessages([
                    'status' => 'Your invitation has already been responded to and cannot be changed.',
                ]);
            }

            $participant->forceFill([
                'invitation_status' => $status,
                'responded_at' => now(),
            ])->save();

            $this->activity->log(
                $locked,
                $actor,
                $status === MeetingInvitationStatus::Accepted
                    ? MeetingActivityAction::InvitationAccepted
                    : MeetingActivityAction::InvitationDeclined,
                ['invitationStatus' => $current->value],
                ['invitationStatus' => $status->value],
                ['userId' => $actor->public_id, 'name' => $actor->name],
            );

            $locked->loadMissing('organizer');

            if ($locked->organizer !== null) {
                $this->notifications->invitationResponded($locked, $locked->organizer, $actor, $status);
            }

            return $locked;
        });
    }

    /**
     * @param  array<int, string>  $participantIds
     */
    public function addParticipants(Meeting $meeting, User $actor, array $participantIds): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor, $participantIds): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $deal = $locked->deal_id === null ? null : Deal::query()->find($locked->deal_id);
            $participants = $this->resolveParticipants($participantIds, $actor, $deal);

            $existingIds = $locked->participants()->pluck('user_id')->all();
            $alreadyInvited = $participants->filter(
                fn (User $participant): bool => in_array($participant->id, $existingIds, true),
            );

            if ($alreadyInvited->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'participantIds' => 'One or more selected users have already been invited.',
                ]);
            }

            $this->assertInvitationLimits($actor, $participants);

            foreach ($participants as $participant) {
                $locked->participants()->create([
                    'user_id' => $participant->id,
                    'invitation_status' => MeetingInvitationStatus::Pending,
                ]);

                $this->activity->log(
                    $locked,
                    $actor,
                    MeetingActivityAction::ParticipantInvited,
                    [],
                    [],
                    ['userId' => $participant->public_id, 'name' => $participant->name],
                );

                $this->notifications->invited($locked, $participant, $actor);
            }

            return $locked;
        });
    }

    public function removeParticipant(Meeting $meeting, User $actor, User $participant): Meeting
    {
        return DB::transaction(function () use ($meeting, $actor, $participant): Meeting {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $this->guardScheduled($locked);

            $invitation = $locked->participants()->where('user_id', $participant->id)->first();

            if ($invitation === null) {
                throw (new ModelNotFoundException)->setModel(MeetingParticipant::class);
            }

            $invitation->delete();

            $this->activity->log(
                $locked,
                $actor,
                MeetingActivityAction::ParticipantRemoved,
                [],
                [],
                ['userId' => $participant->public_id, 'name' => $participant->name],
            );

            return $locked;
        });
    }

    /**
     * Limit how many pending invitations and how many invitations over a
     * rolling window one organizer can direct at a single recipient.
     *
     * @param  Collection<int, User>  $participants
     */
    private function assertInvitationLimits(User $actor, Collection $participants): void
    {
        if ($participants->isEmpty()) {
            return;
        }

        $recipientIds = $participants->pluck('id')->sort()->values()->all();

        // Serialize concurrent invitations to the same recipients so the
        // pending-invitation count cannot be bypassed with parallel requests.
        User::query()
            ->whereIn('id', $recipientIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        $pendingLimit = max(1, (int) config('meeting.pending_invitation_limit_per_recipient', 5));

        $pendingCounts = MeetingParticipant::query()
            ->join('meetings', 'meetings.id', '=', 'meeting_participants.meeting_id')
            ->where('meetings.organizer_id', $actor->id)
            ->where('meetings.status', MeetingStatus::Scheduled->value)
            ->whereIn('meeting_participants.user_id', $recipientIds)
            ->where('meeting_participants.invitation_status', MeetingInvitationStatus::Pending->value)
            ->select('meeting_participants.user_id')
            ->lockForUpdate()
            ->get()
            ->countBy('user_id');

        foreach ($participants as $participant) {
            if (($pendingCounts->get($participant->id) ?? 0) >= $pendingLimit) {
                throw ValidationException::withMessages([
                    'participantIds' => "{$participant->name} already has the maximum number of pending meeting invitations from you.",
                ]);
            }
        }

        $maxAttempts = max(1, (int) config('meeting.invitation_max_per_recipient', 10));
        $decaySeconds = max(1, (int) config('meeting.invitation_window_minutes', 60)) * 60;
        $keys = [];

        foreach ($participants as $participant) {
            $key = 'meeting-invitations:'.$actor->id.':'.$participant->id;

            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                throw new ThrottleRequestsException('Too many meeting invitations have been sent to this participant.', null, [
                    'Retry-After' => RateLimiter::availableIn($key),
                    'X-RateLimit-Limit' => $maxAttempts,
                    'X-RateLimit-Remaining' => 0,
                ]);
            }

            $keys[] = $key;
        }

        foreach ($keys as $key) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    private function guardScheduled(Meeting $meeting): void
    {
        if (! $meeting->isScheduled()) {
            throw ValidationException::withMessages([
                'status' => 'This meeting is no longer scheduled and cannot be changed.',
            ]);
        }
    }

    /**
     * @param  array<int, string>  $participantIds
     * @return Collection<int, User>
     */
    private function resolveParticipants(array $participantIds, User $actor, ?Deal $deal = null): Collection
    {
        $ids = array_values(array_unique(array_map('strval', $participantIds)));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'participantIds' => 'At least one participant must be invited.',
            ]);
        }

        /** @var Collection<int, User> $participants */
        $participants = User::query()->whereIn('public_id', $ids)->get();

        if ($participants->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'participantIds' => 'One or more selected participants could not be found.',
            ]);
        }

        foreach ($participants as $participant) {
            if ($participant->is($actor)) {
                throw ValidationException::withMessages([
                    'participantIds' => 'You cannot invite yourself as a meeting participant.',
                ]);
            }

            if (! $participant->hasRole(UserRole::Entrepreneur, UserRole::Investor)) {
                throw ValidationException::withMessages([
                    'participantIds' => 'Only entrepreneurs and investors can be invited to meetings.',
                ]);
            }

            if ($deal !== null && ! $deal->isParticipant($participant)) {
                throw ValidationException::withMessages([
                    'participantIds' => 'Every participant in a deal meeting must be a participant in that deal.',
                ]);
            }
        }

        return $participants;
    }

    /**
     * @param  array<int, User>  $participants
     */
    private function resolveDeal(?string $publicId, User $actor, array $participants = []): ?Deal
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        $deal = Deal::query()->where('public_id', $publicId)->firstOrFail();

        if (! $deal->isParticipant($actor)) {
            throw ValidationException::withMessages([
                'dealId' => 'You must be a participant in the selected deal.',
            ]);
        }

        foreach ($participants as $participant) {
            if (! $deal->isParticipant($participant)) {
                throw ValidationException::withMessages([
                    'dealId' => 'Every meeting participant must be a participant in the selected deal.',
                ]);
            }
        }

        return $deal;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private function resolveSchedule(array $data, ?Meeting $meeting = null): array
    {
        $timezone = $data['timezone'] ?? $meeting?->timezone ?? 'UTC';
        $startsProvided = array_key_exists('startsAt', $data);
        $endsProvided = array_key_exists('endsAt', $data);

        if ($startsProvided) {
            $startsAt = MeetingSchedule::toUtc((string) $data['startsAt'], $timezone);
        } elseif ($meeting !== null && $meeting->starts_at !== null) {
            $startsAt = CarbonImmutable::createFromInterface($meeting->starts_at)->utc();
        } else {
            throw ValidationException::withMessages([
                'startsAt' => 'A start date and time is required.',
            ]);
        }

        if ($endsProvided) {
            $endsAt = MeetingSchedule::toUtc((string) $data['endsAt'], $timezone);
        } elseif ($meeting !== null && $meeting->ends_at !== null) {
            $endsAt = CarbonImmutable::createFromInterface($meeting->ends_at)->utc();
        } else {
            throw ValidationException::withMessages([
                'endsAt' => 'An end date and time is required.',
            ]);
        }

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'endsAt' => 'The meeting end time must be after the start time.',
            ]);
        }

        if ($startsAt->diffInHours($endsAt) > 24) {
            throw ValidationException::withMessages([
                'endsAt' => 'A meeting cannot be longer than 24 hours.',
            ]);
        }

        if ($startsProvided && $startsAt->lessThan(now()->subMinute())) {
            throw ValidationException::withMessages([
                'startsAt' => 'A meeting cannot be scheduled in the past.',
            ]);
        }

        return [$startsAt, $endsAt, $timezone];
    }

    private function assertLocation(MeetingType $type, ?string $location): void
    {
        if ($type === MeetingType::InPerson && ($location === null || $location === '')) {
            throw ValidationException::withMessages([
                'location' => 'A location is required for in-person meetings.',
            ]);
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  callable(User): void  $callback
     */
    private function notifyParticipants(Meeting $meeting, User $actor, callable $callback): void
    {
        $meeting->loadMissing('participants.user');

        foreach ($meeting->participants as $participant) {
            if ($participant->invitation_status === MeetingInvitationStatus::Declined) {
                continue;
            }

            $recipient = $participant->user;

            if ($recipient === null || $recipient->is($actor)) {
                continue;
            }

            $callback($recipient);
        }
    }
}
