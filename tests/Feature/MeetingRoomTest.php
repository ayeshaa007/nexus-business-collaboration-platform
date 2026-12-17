<?php

namespace Tests\Feature;

use App\Enums\MeetingActivityAction;
use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Models\Meeting;
use App\Models\MeetingRoom;
use App\Models\MeetingSignal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingRoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/meetings/anything/room')->assertUnauthorized();
        $this->postJson('/api/v1/meetings/anything/room/start')->assertUnauthorized();
        $this->postJson('/api/v1/meetings/anything/room/join')->assertUnauthorized();
        $this->postJson('/api/v1/meeting-rooms/anything/heartbeat')->assertUnauthorized();
        $this->postJson('/api/v1/meeting-rooms/anything/leave')->assertUnauthorized();
        $this->postJson('/api/v1/meeting-rooms/anything/end')->assertUnauthorized();
        $this->getJson('/api/v1/meeting-rooms/anything/signals')->assertUnauthorized();
        $this->postJson('/api/v1/meeting-rooms/anything/signals', [])->assertUnauthorized();
    }

    public function test_only_the_organizer_can_start_a_virtual_scheduled_room(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertForbidden();

        $inPerson = $this->meetingWithInvitee(MeetingType::InPerson)[2];

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$inPerson->public_id}/room/start")
            ->assertForbidden();

        $cancelled = $this->meetingWithInvitee(status: MeetingStatus::Cancelled)[2];

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$cancelled->public_id}/room/start")
            ->assertForbidden();

        $response = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated()
            ->assertJsonPath('data.room.status', 'active')
            ->assertJsonPath('data.room.meetingId', $meeting->public_id);

        $roomId = $response->json('data.room.id');

        // Starting an already active room is idempotent.
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated()
            ->assertJsonPath('data.room.id', $roomId);

        $this->assertDatabaseCount('meeting_rooms', 1);
        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::RoomStarted->value)->count(),
        );
    }

    public function test_accepted_participants_join_and_receive_hashed_short_lived_tokens(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $pending = User::factory()->investor()->create();
        $declined = User::factory()->investor()->create();
        $outsider = User::factory()->investor()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([$pending, $declined] as $user) {
            $meeting->participants()->create([
                'user_id' => $user->id,
                'invitation_status' => $user === $pending
                    ? MeetingInvitationStatus::Pending
                    : MeetingInvitationStatus::Declined,
            ]);
        }

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $organizerJoin = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk()
            ->assertJsonPath('data.room.status', 'active')
            ->assertJsonPath('data.participants.0.user.id', $organizer->public_id);

        $token = $organizerJoin->json('data.session.token');

        $this->assertIsString($token);
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseMissing('meeting_room_sessions', ['token_hash' => $token]);
        $this->assertDatabaseHas('meeting_room_sessions', [
            'meeting_room_id' => MeetingRoom::query()->firstOrFail()->id,
            'user_id' => $organizer->id,
            'token_hash' => hash('sha256', $token),
        ]);

        $inviteeJoin = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $this->assertCount(2, $inviteeJoin->json('data.participants'));
        $this->assertIsArray($inviteeJoin->json('data.iceServers'));

        foreach ([$pending, $declined, $outsider, $admin] as $user) {
            $this->actingAs($user)
                ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
                ->assertForbidden();
        }

        $this->actingAs($outsider)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->assertForbidden();

        $this->assertDatabaseCount('meeting_room_sessions', 2);
    }

    public function test_turn_credentials_are_short_lived_and_scoped_per_participant(): void
    {
        config()->set('meeting.stun_urls', ['stun:stun.example.test:3478']);
        config()->set('meeting.turn_urls', ['turn:turn.example.test:3478']);
        config()->set('meeting.turn_secret', 'test-turn-secret');
        config()->set('meeting.turn_credential_ttl_seconds', 900);

        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $before = now()->getTimestamp();

        $organizerJoin = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $inviteeJoin = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $organizerTurn = collect($organizerJoin->json('data.iceServers'))
            ->first(fn (array $server): bool => isset($server['username']));
        $inviteeTurn = collect($inviteeJoin->json('data.iceServers'))
            ->first(fn (array $server): bool => isset($server['username']));

        $this->assertIsArray($organizerTurn);
        $this->assertIsArray($inviteeTurn);
        $this->assertSame(['turn:turn.example.test:3478'], $organizerTurn['urls']);
        $this->assertNotSame($organizerTurn['username'], $inviteeTurn['username']);
        $this->assertNotSame($organizerTurn['credential'], $inviteeTurn['credential']);
        $this->assertNotSame('test-turn-secret', $organizerTurn['credential']);

        $this->assertMatchesRegularExpression(
            '/^(\d+):'.preg_quote($organizer->public_id, '/').'$/',
            $organizerTurn['username'],
        );

        [$expiry] = array_map('intval', explode(':', $organizerTurn['username'], 2));
        $this->assertGreaterThanOrEqual($before + 900, $expiry);
        $this->assertLessThanOrEqual($before + 930, $expiry);

        $expected = base64_encode(hash_hmac(
            'sha1',
            $organizerTurn['username'],
            'test-turn-secret',
            true,
        ));
        $this->assertSame($expected, $organizerTurn['credential']);
        $this->assertMatchesRegularExpression(
            '/^(\d+):'.preg_quote($invitee->public_id, '/').'$/',
            $inviteeTurn['username'],
        );
    }

    public function test_turn_is_not_exposed_without_a_shared_secret(): void
    {
        config()->set('meeting.stun_urls', ['stun:stun.example.test:3478']);
        config()->set('meeting.turn_urls', ['turn:turn.example.test:3478']);
        config()->set('meeting.turn_secret', '');

        [$organizer, , $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $join = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $servers = collect($join->json('data.iceServers'));

        $this->assertCount(1, $servers);
        $this->assertSame(['stun:stun.example.test:3478'], $servers->first()['urls']);
        $this->assertFalse($servers->contains(fn (array $server): bool => isset($server['username'])));
    }

    public function test_join_requires_the_organizer_to_start_and_rejects_ended_rooms(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertStatus(409);

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/complete")
            ->assertOk();

        $this->assertDatabaseHas('meeting_rooms', [
            'meeting_id' => $meeting->id,
            'status' => 'ended',
        ]);

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertForbidden();
    }

    public function test_join_window_and_virtual_meeting_restrictions_are_enforced(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee(startsAt: now()->addHours(2), endsAt: now()->addHours(3));

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('meeting');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertUnprocessable();

        [$pastOrganizer, , $past] = $this->meetingWithInvitee(startsAt: now()->subHours(3), endsAt: now()->subHours(2));

        $this->actingAs($pastOrganizer)
            ->postJson("/api/v1/meetings/{$past->public_id}/room/start")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('meeting');

        $this->actingAs($pastOrganizer)
            ->getJson("/api/v1/meetings/{$past->public_id}/room")
            ->assertOk()
            ->assertJsonPath('data.isJoinWindowOpen', false)
            ->assertJsonPath('data.room', null);
    }

    public function test_room_tokens_are_required_bound_to_the_user_and_expire(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $join = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $roomId = $join->json('data.room.id');
        $token = $join->json('data.session.token');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat")
            ->assertUnauthorized();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => 'invalid-token'])
            ->assertUnauthorized();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertUnauthorized();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertOk()
            ->assertJsonPath('data.participants.0.user.id', $organizer->public_id);

        $this->travel(241)->minutes();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertUnauthorized();
    }

    public function test_signals_are_exchanged_only_between_room_participants(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $outsider = User::factory()->investor()->create();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $organizerToken = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $inviteeToken = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $roomId = $this->actingAs($organizer)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'offer',
                'targetId' => $invitee->public_id,
                'payload' => ['sdp' => 'offer-sdp', 'type' => 'offer'],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertCreated()
            ->assertJsonPath('data.signal.type', 'offer');

        $inviteePoll = $this->actingAs($invitee)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $inviteeToken])
            ->assertOk()
            ->assertJsonCount(1, 'data.signals')
            ->assertJsonPath('data.signals.0.type', 'offer')
            ->assertJsonPath('data.signals.0.senderId', $organizer->public_id);

        $firstCursor = (int) $inviteePoll->json('data.cursor');
        $this->assertGreaterThan(0, $firstCursor);
        $this->assertSame($firstCursor, (int) $inviteePoll->json('data.signals.0.id'));

        $this->actingAs($organizer)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $organizerToken])
            ->assertOk()
            ->assertJsonCount(0, 'data.signals')
            ->assertJsonPath('data.cursor', 0);

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'answer',
                'targetId' => $organizer->public_id,
                'payload' => ['sdp' => 'answer-sdp'],
            ], ['X-Meeting-Token' => $inviteeToken])
            ->assertCreated();

        $organizerPoll = $this->actingAs($organizer)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since={$firstCursor}", ['X-Meeting-Token' => $organizerToken])
            ->assertOk()
            ->assertJsonCount(1, 'data.signals')
            ->assertJsonPath('data.signals.0.type', 'answer');

        $secondCursor = (int) $organizerPoll->json('data.cursor');
        $this->assertGreaterThan($firstCursor, $secondCursor);
        $this->assertSame($secondCursor, (int) $organizerPoll->json('data.signals.0.id'));

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'media_state',
                'payload' => ['micOn' => false, 'camOn' => true],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertCreated();

        $inviteePollAfterMedia = $this->actingAs($invitee)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since={$secondCursor}", ['X-Meeting-Token' => $inviteeToken])
            ->assertOk()
            ->assertJsonCount(1, 'data.signals')
            ->assertJsonPath('data.signals.0.type', 'media_state');

        $this->assertGreaterThan($secondCursor, (int) $inviteePollAfterMedia->json('data.cursor'));

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'offer',
                'targetId' => $outsider->public_id,
                'payload' => ['sdp' => 'offer-sdp'],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('targetId');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'offer',
                'payload' => ['sdp' => 'offer-sdp'],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('targetId');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'room_ended',
                'payload' => [],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'ice',
                'targetId' => $invitee->public_id,
                'payload' => ['candidate' => str_repeat('a', 20000)],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payload');

        $this->actingAs($outsider)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $organizerToken])
            ->assertUnauthorized();
    }

    public function test_signal_cursors_are_scoped_to_each_room(): void
    {
        [$organizerA, $inviteeA, $meetingA] = $this->meetingWithInvitee();
        [$organizerB, $inviteeB, $meetingB] = $this->meetingWithInvitee();

        $this->actingAs($organizerA)
            ->postJson("/api/v1/meetings/{$meetingA->public_id}/room/start")
            ->assertCreated();
        $this->actingAs($organizerB)
            ->postJson("/api/v1/meetings/{$meetingB->public_id}/room/start")
            ->assertCreated();

        $tokenA = $this->actingAs($organizerA)
            ->postJson("/api/v1/meetings/{$meetingA->public_id}/room/join")
            ->assertOk();

        $inviteeTokenA = $this->actingAs($inviteeA)
            ->postJson("/api/v1/meetings/{$meetingA->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $roomIdA = $tokenA->json('data.room.id');
        $tokenA = $tokenA->json('data.session.token');

        $tokenB = $this->actingAs($organizerB)
            ->postJson("/api/v1/meetings/{$meetingB->public_id}/room/join")
            ->assertOk();

        $inviteeTokenB = $this->actingAs($inviteeB)
            ->postJson("/api/v1/meetings/{$meetingB->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $roomIdB = $tokenB->json('data.room.id');
        $tokenB = $tokenB->json('data.session.token');

        // Advance the global signal id sequence in another room first.
        $this->actingAs($organizerB)
            ->postJson("/api/v1/meeting-rooms/{$roomIdB}/signals", [
                'type' => 'media_state',
                'payload' => ['micOn' => true, 'camOn' => true],
            ], ['X-Meeting-Token' => $tokenB])
            ->assertCreated()
            ->assertJsonPath('data.signal.id', 1);

        $roomASignal = $this->actingAs($organizerA)
            ->postJson("/api/v1/meeting-rooms/{$roomIdA}/signals", [
                'type' => 'offer',
                'targetId' => $inviteeA->public_id,
                'payload' => ['sdp' => 'offer-sdp'],
            ], ['X-Meeting-Token' => $tokenA])
            ->assertCreated();

        $this->assertSame(1, (int) $roomASignal->json('data.signal.id'));
        $this->assertGreaterThan(
            (int) $roomASignal->json('data.signal.id'),
            (int) MeetingSignal::query()
                ->where('meeting_room_id', MeetingRoom::query()->where('public_id', $roomIdA)->value('id'))
                ->value('id'),
        );

        $this->actingAs($inviteeA)
            ->getJson("/api/v1/meeting-rooms/{$roomIdA}/signals?since=0", ['X-Meeting-Token' => $inviteeTokenA])
            ->assertOk()
            ->assertJsonCount(1, 'data.signals')
            ->assertJsonPath('data.signals.0.id', 1)
            ->assertJsonPath('data.cursor', 1);

        // The other room's sequence is independent even though it holds a
        // later global primary key.
        $this->actingAs($inviteeB)
            ->getJson("/api/v1/meeting-rooms/{$roomIdB}/signals?since=0", ['X-Meeting-Token' => $inviteeTokenB])
            ->assertOk()
            ->assertJsonCount(1, 'data.signals')
            ->assertJsonPath('data.signals.0.type', 'media_state')
            ->assertJsonPath('data.signals.0.id', 1)
            ->assertJsonPath('data.cursor', 1);
    }

    public function test_session_descriptions_keep_their_crlf_terminator(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $organizerToken = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        $roomId = $this->actingAs($organizer)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        // Request sanitising trims trailing whitespace from JSON strings. A
        // browser rejects an SDP without its terminating CRLF, so the API must
        // restore it before the description is relayed to the other peer.
        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/signals", [
                'type' => 'offer',
                'targetId' => $invitee->public_id,
                'payload' => ['sdp' => "v=0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\na=mid:0"],
            ], ['X-Meeting-Token' => $organizerToken])
            ->assertCreated()
            ->assertJsonPath(
                'data.signal.payload.sdp',
                "v=0\r\nm=audio 9 UDP/TLS/RTP/SAVPF 111\r\na=mid:0\r\n",
            );
    }

    public function test_heartbeat_and_leave_update_presence_and_invalidate_old_tokens(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $organizerToken = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $inviteeToken = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $roomId = $this->actingAs($organizer)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $organizerToken])
            ->assertOk()
            ->assertJsonCount(2, 'data.participants');

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/leave", [], ['X-Meeting-Token' => $inviteeToken])
            ->assertOk();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $organizerToken])
            ->assertOk()
            ->assertJsonCount(1, 'data.participants');

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $inviteeToken])
            ->assertForbidden();

        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::RoomLeft->value)->count(),
        );

        $newInviteeToken = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk()
            ->json('data.session.token');

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $inviteeToken])
            ->assertForbidden();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $newInviteeToken])
            ->assertOk();
    }

    public function test_only_the_organizer_can_end_the_room_and_ending_is_terminal(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $organizerToken = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $inviteeToken = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $roomId = $this->actingAs($organizer)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/end", [], ['X-Meeting-Token' => $inviteeToken])
            ->assertForbidden();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/end", [], ['X-Meeting-Token' => $organizerToken])
            ->assertOk()
            ->assertJsonPath('data.room.status', 'ended');

        $this->assertDatabaseHas('meeting_room_sessions', [
            'meeting_room_id' => MeetingRoom::query()->firstOrFail()->id,
            'ended_reason' => 'room_ended',
        ]);

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/end", [], ['X-Meeting-Token' => $organizerToken])
            ->assertForbidden();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $inviteeToken])
            ->assertStatus(409);

        $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertStatus(409);

        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::RoomEnded->value)->count(),
        );
    }

    public function test_cancelling_a_meeting_ends_an_active_room_and_revokes_access(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $token = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $roomId = $this->actingAs($invitee)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/cancel", ['reason' => 'No longer needed'])
            ->assertOk();

        $this->assertDatabaseHas('meeting_rooms', [
            'meeting_id' => $meeting->id,
            'status' => 'ended',
        ]);

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertStatus(409);

        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::RoomEnded->value)->count(),
        );
    }

    public function test_removed_participants_lose_room_access_immediately(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $token = $this->actingAs($invitee)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->json('data.session.token');

        $roomId = $this->actingAs($invitee)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/room")
            ->json('data.room.id');

        $this->actingAs($organizer)
            ->deleteJson("/api/v1/meetings/{$meeting->public_id}/participants/{$invitee->public_id}")
            ->assertOk();

        $this->actingAs($invitee)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: User, 2: Meeting}
     */
    private function meetingWithInvitee(
        MeetingType $type = MeetingType::Virtual,
        MeetingStatus $status = MeetingStatus::Scheduled,
        $startsAt = null,
        $endsAt = null,
    ): array {
        $organizer = User::factory()->entrepreneur()->create();
        $invitee = User::factory()->investor()->create();

        $meeting = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'title' => 'Phase 9 room test',
            'status' => $status,
            'meeting_type' => $type,
            'starts_at' => $startsAt ?? now()->subMinute(),
            'ends_at' => $endsAt ?? now()->addHour(),
            'cancelled_at' => $status === MeetingStatus::Cancelled ? now() : null,
            'completed_at' => $status === MeetingStatus::Completed ? now() : null,
        ]);

        $meeting->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Accepted,
        ]);

        return [$organizer, $invitee, $meeting->refresh()];
    }
}
