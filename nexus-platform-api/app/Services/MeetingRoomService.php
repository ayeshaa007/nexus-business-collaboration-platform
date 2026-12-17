<?php

namespace App\Services;

use App\Enums\MeetingActivityAction;
use App\Enums\MeetingSignalType;
use App\Http\Resources\MeetingRoomParticipantResource;
use App\Http\Resources\MeetingRoomResource;
use App\Http\Resources\MeetingSignalResource;
use App\Models\Meeting;
use App\Models\MeetingRoom;
use App\Models\MeetingRoomSession;
use App\Models\MeetingSignal;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MeetingRoomService
{
    public function __construct(
        private readonly MeetingActivityService $activity,
    ) {}

    /**
     * Room information for the pre-join screen. Never includes a token.
     *
     * @return array<string, mixed>
     */
    public function describe(Meeting $meeting, User $viewer): array
    {
        $meeting->loadMissing(['room.sessions.user', 'room.startedBy', 'room.endedBy', 'organizer']);
        $room = $meeting->room;
        $gate = Gate::forUser($viewer);

        return [
            'room' => $room === null ? null : new MeetingRoomResource($room),
            'access' => [
                'canStart' => $gate->allows('startRoom', $meeting),
                'canJoin' => $gate->allows('joinRoom', $meeting),
                'canEnd' => $gate->allows('endRoom', $meeting),
            ],
            'joinOpensAt' => $this->joinOpensAt($meeting)->toIso8601String(),
            'joinClosesAt' => $this->joinClosesAt($meeting)->toIso8601String(),
            'isJoinWindowOpen' => $this->isWithinJoinWindow($meeting),
            'message' => $this->accessMessage($meeting, $room, $viewer),
        ];
    }

    /**
     * Explicitly open the room. Only the meeting organizer may call this.
     */
    public function start(Meeting $meeting, User $actor): MeetingRoom
    {
        return DB::transaction(function () use ($meeting, $actor): MeetingRoom {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            $existing = MeetingRoom::query()
                ->where('meeting_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (! $existing->isActive()) {
                    throw new HttpException(409, 'This meeting room has already ended.');
                }

                return $existing;
            }

            $this->assertWithinJoinWindow($locked);

            $room = MeetingRoom::query()->create([
                'meeting_id' => $locked->id,
                'status' => 'active',
                'started_at' => now(),
                'started_by_id' => $actor->id,
            ]);

            $this->activity->log(
                $locked,
                $actor,
                MeetingActivityAction::RoomStarted,
                [],
                ['status' => $room->status->value],
                ['roomId' => $room->public_id],
            );

            return $room;
        });
    }

    /**
     * Issue a short-lived, opaque room token. The plain token is returned once
     * and only its hash is persisted.
     *
     * @return array<string, mixed>
     */
    public function join(Meeting $meeting, User $actor, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        $result = DB::transaction(function () use ($meeting, $actor, $ipAddress, $userAgent): array {
            /** @var Meeting $locked */
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();

            /** @var MeetingRoom|null $room */
            $room = MeetingRoom::query()
                ->where('meeting_id', $locked->id)
                ->lockForUpdate()
                ->first();

            $this->assertWithinJoinWindow($locked);

            if ($room === null) {
                throw new HttpException(409, 'The organizer has not started this meeting room yet.');
            }

            if (! $room->isActive()) {
                throw new HttpException(409, 'This meeting room has ended.');
            }

            // Rejoining invalidates the previous token for this user so a
            // second tab cannot silently act as the same participant.
            $room->sessions()
                ->where('user_id', $actor->id)
                ->whereNull('left_at')
                ->update([
                    'left_at' => now(),
                    'ended_reason' => 'rejoined',
                ]);

            $token = Str::random(64);
            $expiresAt = now()->addMinutes((int) config('meeting.session_ttl_minutes'));

            $session = $room->sessions()->create([
                'user_id' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'joined_at' => now(),
                'last_seen_at' => now(),
                'expires_at' => $expiresAt,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 255, ''),
            ]);

            $this->activity->log(
                $locked,
                $actor,
                MeetingActivityAction::RoomJoined,
                [],
                [],
                ['roomId' => $room->public_id, 'sessionId' => $session->public_id],
            );

            $cursor = (int) MeetingSignal::query()
                ->where('meeting_room_id', $room->id)
                ->max('room_sequence');

            return [
                'room' => $room,
                'session' => $session,
                'token' => $token,
                'cursor' => $cursor,
            ];
        });

        /** @var MeetingRoom $room */
        $room = $result['room'];
        /** @var MeetingRoomSession $session */
        $session = $result['session'];

        $this->loadRoom($room);

        return [
            'room' => new MeetingRoomResource($room),
            'session' => [
                'id' => $session->public_id,
                'joinedAt' => $session->joined_at->toIso8601String(),
                'expiresAt' => $session->expires_at->toIso8601String(),
                'token' => $result['token'],
            ],
            'participants' => $this->presence($room),
            'signalCursor' => $result['cursor'],
            'iceServers' => $this->iceServers($actor),
            'serverTime' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function heartbeat(MeetingRoom $room, User $actor, ?string $token): array
    {
        $session = $this->authenticate($room, $token, $actor);

        if (! $room->isActive()) {
            throw new HttpException(409, 'This meeting room has ended.');
        }

        $session->forceFill(['last_seen_at' => now()])->save();

        $this->loadRoom($room);

        return [
            'room' => new MeetingRoomResource($room),
            'participants' => $this->presence($room),
            'sessionId' => $session->public_id,
            'serverTime' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function leave(MeetingRoom $room, User $actor, ?string $token): array
    {
        $session = $this->authenticate($room, $token, $actor, allowEnded: true);

        DB::transaction(function () use ($room, $actor, $session): void {
            if ($session->left_at === null) {
                $session->forceFill([
                    'left_at' => now(),
                    'ended_reason' => 'left',
                ])->save();

                $this->activity->log(
                    $room->meeting,
                    $actor,
                    MeetingActivityAction::RoomLeft,
                    [],
                    [],
                    ['roomId' => $room->public_id, 'sessionId' => $session->public_id],
                );

                $this->broadcast($room, $actor, MeetingSignalType::PeerLeft, [
                    'userId' => $actor->public_id,
                    'sessionId' => $session->public_id,
                ]);
            }
        });

        $this->loadRoom($room);

        return [
            'room' => new MeetingRoomResource($room),
            'participants' => $this->presence($room),
        ];
    }

    /**
     * End the room for everyone. Only the meeting organizer may do this.
     *
     * @return array<string, mixed>
     */
    public function end(MeetingRoom $room, User $actor, ?string $token): array
    {
        $this->authenticate($room, $token, $actor, allowEnded: true);

        $room = DB::transaction(function () use ($room, $actor): MeetingRoom {
            /** @var MeetingRoom $locked */
            $locked = MeetingRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw new HttpException(409, 'This meeting room has already ended.');
            }

            $locked->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
                'ended_by_id' => $actor->id,
            ])->save();

            $locked->sessions()
                ->whereNull('left_at')
                ->update([
                    'left_at' => now(),
                    'ended_reason' => 'room_ended',
                ]);

            $this->activity->log(
                $locked->meeting,
                $actor,
                MeetingActivityAction::RoomEnded,
                [],
                ['status' => $locked->status->value],
                ['roomId' => $locked->public_id],
            );

            $this->broadcast($locked, $actor, MeetingSignalType::RoomEnded, [
                'roomId' => $locked->public_id,
            ]);

            return $locked;
        });

        $this->loadRoom($room);

        return [
            'room' => new MeetingRoomResource($room),
            'participants' => [],
        ];
    }

    /**
     * Called when a meeting is cancelled or completed so an active room cannot
     * remain open after its meeting leaves the scheduled state.
     */
    public function forceEnd(Meeting $meeting, ?User $actor, string $reason): void
    {
        $room = MeetingRoom::query()->where('meeting_id', $meeting->id)->first();

        if ($room === null || ! $room->isActive()) {
            return;
        }

        DB::transaction(function () use ($room, $meeting, $actor, $reason): void {
            /** @var MeetingRoom $locked */
            $locked = MeetingRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                return;
            }

            $locked->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
                'ended_by_id' => $actor?->id,
            ])->save();

            $locked->sessions()
                ->whereNull('left_at')
                ->update([
                    'left_at' => now(),
                    'ended_reason' => $reason,
                ]);

            $this->activity->log(
                $meeting,
                $actor,
                MeetingActivityAction::RoomEnded,
                [],
                ['status' => $locked->status->value],
                ['roomId' => $locked->public_id, 'reason' => $reason],
            );

            $this->broadcast($locked, $actor, MeetingSignalType::RoomEnded, [
                'roomId' => $locked->public_id,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * @return array{signals: array<int, mixed>, cursor: int, serverTime: string}
     */
    public function signals(MeetingRoom $room, User $actor, ?string $token, int $since): array
    {
        $this->authenticate($room, $token, $actor);

        MeetingSignal::query()
            ->where('meeting_room_id', $room->id)
            ->where('expires_at', '<', now())
            ->delete();

        $signals = MeetingSignal::query()
            ->where('meeting_room_id', $room->id)
            ->where('room_sequence', '>', $since)
            ->where('sender_id', '!=', $actor->id)
            ->where('expires_at', '>', now())
            ->where(function ($query) use ($actor): void {
                $query->whereNull('target_user_id')
                    ->orWhere('target_user_id', $actor->id);
            })
            ->with(['sender', 'target'])
            ->orderBy('room_sequence')
            ->limit(100)
            ->get();

        $cursor = $signals->isEmpty()
            ? $since
            : (int) $signals->last()->room_sequence;

        return [
            'signals' => MeetingSignalResource::collection($signals)->resolve(),
            'cursor' => $cursor,
            'serverTime' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function postSignal(
        MeetingRoom $room,
        User $actor,
        ?string $token,
        MeetingSignalType $type,
        ?User $target,
        array $payload,
    ): array {
        $this->authenticate($room, $token, $actor);

        if (! $room->isActive()) {
            throw new HttpException(409, 'This meeting room has ended.');
        }

        if ($type->requiresTarget() && $target === null) {
            throw ValidationException::withMessages([
                'targetId' => 'A target participant is required for this signal.',
            ]);
        }

        if ($target !== null) {
            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'targetId' => 'You cannot send a signal to yourself.',
                ]);
            }

            $targetSession = $room->sessions()
                ->where('user_id', $target->id)
                ->whereNull('left_at')
                ->where('expires_at', '>', now())
                ->first();

            if ($targetSession === null) {
                throw ValidationException::withMessages([
                    'targetId' => 'The target participant is not in this room.',
                ]);
            }
        }

        $signal = $this->createSignal($room, [
            'sender_id' => $actor->id,
            'target_user_id' => $target?->id,
            'type' => $type,
            'payload' => $this->normalizeSignalPayload($type, $payload),
            'expires_at' => now()->addMinutes((int) config('meeting.signal_retention_minutes')),
        ]);

        $signal->load(['sender', 'target']);

        return [
            'signal' => new MeetingSignalResource($signal),
            'serverTime' => now()->toIso8601String(),
        ];
    }

    /**
     * Session descriptions must end with a CRLF. Request sanitising middleware
     * trims trailing whitespace from JSON strings, which makes browsers reject
     * an otherwise valid offer/answer, so restore the terminator here.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeSignalPayload(MeetingSignalType $type, array $payload): array
    {
        if (! in_array($type, [MeetingSignalType::Offer, MeetingSignalType::Answer], true)) {
            return $payload;
        }

        if (! isset($payload['sdp']) || ! is_string($payload['sdp']) || $payload['sdp'] === '') {
            return $payload;
        }

        $payload['sdp'] = rtrim($payload['sdp'], "\r\n")."\r\n";

        return $payload;
    }

    /**
     * Validate an opaque room token against a specific room and user.
     */
    public function authenticate(
        MeetingRoom $room,
        ?string $token,
        User $actor,
        bool $allowEnded = false,
    ): MeetingRoomSession {
        if ($token === null || trim($token) === '') {
            throw new AuthenticationException('Meeting room credentials are required.');
        }

        /** @var MeetingRoomSession|null $session */
        $session = $room->sessions()
            ->where('user_id', $actor->id)
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($session === null) {
            throw new AuthenticationException('Meeting room credentials are invalid.');
        }

        if ($session->isExpired()) {
            throw new AuthenticationException('Meeting room credentials have expired.');
        }

        if (! $room->isActive() && ! $allowEnded) {
            throw new HttpException(409, 'This meeting room has ended.');
        }

        if ($session->left_at !== null) {
            throw new AuthorizationException('This room session has ended.');
        }

        if (! Gate::forUser($actor)->allows('joinRoom', $room->meeting)) {
            throw new AuthorizationException('You are no longer authorized to access this meeting room.');
        }

        return $session;
    }

    /**
     * @return array<int, mixed>
     */
    public function presence(MeetingRoom $room): array
    {
        $staleBefore = now()->subSeconds((int) config('meeting.presence_stale_seconds'));

        /** @var Collection<int, MeetingRoomSession> $sessions */
        $sessions = $room->sessions()
            ->with('user')
            ->whereNull('left_at')
            ->where('expires_at', '>', now())
            ->where('last_seen_at', '>=', $staleBefore)
            ->orderBy('joined_at')
            ->get();

        return MeetingRoomParticipantResource::collection($sessions)->resolve();
    }

    /**
     * Build ICE servers for one participant. TURN credentials use the coturn
     * REST API shared-secret scheme: a time-limited username and an HMAC-SHA1
     * credential derived from it. No reusable static credential is exposed.
     *
     * @return array<int, array<string, mixed>>
     */
    public function iceServers(?User $actor = null): array
    {
        $servers = [];

        if (config('meeting.stun_urls') !== []) {
            $servers[] = ['urls' => config('meeting.stun_urls')];
        }

        $turnUrls = config('meeting.turn_urls', []);
        $secret = (string) config('meeting.turn_secret', '');

        if ($turnUrls !== [] && $secret !== '' && $actor !== null) {
            $ttl = max(60, (int) config('meeting.turn_credential_ttl_seconds', 3600));
            $username = now()->addSeconds($ttl)->getTimestamp().':'.$actor->public_id;

            $servers[] = [
                'urls' => $turnUrls,
                'username' => $username,
                'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true)),
            ];
        }

        return $servers;
    }

    public function joinOpensAt(Meeting $meeting): CarbonInterface
    {
        return $meeting->starts_at->copy()->subMinutes((int) config('meeting.join_window_minutes'));
    }

    public function joinClosesAt(Meeting $meeting): CarbonInterface
    {
        return $meeting->ends_at->copy()->addMinutes((int) config('meeting.grace_minutes'));
    }

    public function isWithinJoinWindow(Meeting $meeting): bool
    {
        $now = now();

        return $now->greaterThanOrEqualTo($this->joinOpensAt($meeting))
            && $now->lessThanOrEqualTo($this->joinClosesAt($meeting));
    }

    private function assertWithinJoinWindow(Meeting $meeting): void
    {
        if (now()->lessThan($this->joinOpensAt($meeting))) {
            throw ValidationException::withMessages([
                'meeting' => 'This meeting room opens at '.$this->joinOpensAt($meeting)->toDayDateTimeString().'.',
            ]);
        }

        if (now()->greaterThan($this->joinClosesAt($meeting))) {
            throw ValidationException::withMessages([
                'meeting' => 'The joining window for this meeting has closed.',
            ]);
        }
    }

    private function accessMessage(Meeting $meeting, ?MeetingRoom $room, User $viewer): ?string
    {
        if (! $meeting->isScheduled()) {
            return 'This meeting is no longer active.';
        }

        if ($meeting->meeting_type->value !== 'virtual') {
            return 'Video rooms are only available for virtual meetings.';
        }

        if ($room !== null && ! $room->isActive()) {
            return 'This meeting room has ended.';
        }

        if (! $this->isWithinJoinWindow($meeting)) {
            return now()->lessThan($this->joinOpensAt($meeting))
                ? 'This meeting room opens at '.$this->joinOpensAt($meeting)->toDayDateTimeString().'.'
                : 'The joining window for this meeting has closed.';
        }

        if ($room === null && ! $meeting->isOrganizer($viewer)) {
            return 'Waiting for the organizer to start the meeting room.';
        }

        return null;
    }

    private function loadRoom(MeetingRoom $room): void
    {
        $room->load(['meeting', 'sessions.user', 'startedBy', 'endedBy']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function broadcast(
        MeetingRoom $room,
        ?User $actor,
        MeetingSignalType $type,
        array $payload,
    ): void {
        $this->createSignal($room, [
            'sender_id' => $actor?->id ?? $room->started_by_id ?? $room->meeting->organizer_id,
            'target_user_id' => null,
            'type' => $type,
            'payload' => $payload,
            'expires_at' => now()->addMinutes((int) config('meeting.signal_retention_minutes')),
        ]);
    }

    /**
     * Allocate the next room-local signal sequence while serializing concurrent
     * sends to the same room, so cursors never expose the global signal id.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createSignal(MeetingRoom $room, array $attributes): MeetingSignal
    {
        return DB::transaction(function () use ($room, $attributes): MeetingSignal {
            /** @var MeetingRoom $locked */
            $locked = MeetingRoom::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();

            $nextSequence = (int) MeetingSignal::query()
                ->where('meeting_room_id', $locked->id)
                ->max('room_sequence') + 1;

            return $locked->signals()->create([
                ...$attributes,
                'room_sequence' => $nextSequence,
            ]);
        });
    }
}
