<?php

namespace Tests\Feature;

use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingType;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MeetingRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Rate limiter counters live in the array cache store; keep tests isolated.
        Cache::flush();
    }

    public function test_normal_signalling_requests_use_the_dedicated_limiter(): void
    {
        [$organizer, $roomId, $token] = $this->startedRoom();

        $response = $this->actingAs($organizer)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $token])
            ->assertOk();

        // The dedicated signalling limiter (240/min) produced the headers; the
        // general 60/min API limiter must not have applied.
        $response->assertHeader('X-RateLimit-Limit', '240');
    }

    public function test_signalling_requests_are_not_cut_off_by_the_general_api_limit(): void
    {
        [$organizer, $roomId, $token] = $this->startedRoom();

        // The old global cap stopped callers at 60 requests/minute, which is
        // below the ~60 signals/minute plus heartbeats a live call produces.
        for ($i = 1; $i <= 75; $i++) {
            $this->actingAs($organizer)
                ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $token])
                ->assertOk();
        }
    }

    public function test_signalling_requests_beyond_the_dedicated_limit_are_throttled(): void
    {
        [$organizer, $roomId, $token] = $this->startedRoom();

        for ($i = 1; $i <= 240; $i++) {
            $this->actingAs($organizer)
                ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $token])
                ->assertOk();
        }

        $this->actingAs($organizer)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $token])
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests.')
            ->assertJsonPath('success', false)
            ->assertHeader('Retry-After');
    }

    public function test_presence_heartbeats_have_their_own_limiter_and_still_update_presence(): void
    {
        [$organizer, $roomId, $token] = $this->startedRoom();

        $response = $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertOk()
            ->assertJsonCount(1, 'data.participants');

        $response->assertHeader('X-RateLimit-Limit', '120');

        for ($i = 2; $i <= 120; $i++) {
            $this->actingAs($organizer)
                ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
                ->assertOk();
        }

        $this->actingAs($organizer)
            ->postJson("/api/v1/meeting-rooms/{$roomId}/heartbeat", [], ['X-Meeting-Token' => $token])
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_meeting_room_endpoints_are_separate_from_the_general_api_quota(): void
    {
        [$organizer, $roomId, $token] = $this->startedRoom();

        // Room setup itself consumes a few general-API requests; reset the
        // counters so the quota assertions start from a clean slate.
        Cache::flush();

        // Spend the entire general API allowance on a normal endpoint.
        for ($i = 1; $i <= 60; $i++) {
            $this->actingAs($organizer)->getJson('/api/v1/profile')->assertOk();
        }

        $this->actingAs($organizer)
            ->getJson('/api/v1/profile')
            ->assertStatus(429);

        // Signalling is exempt from the general limiter, so it still works
        // after the general quota is exhausted.
        $this->actingAs($organizer)
            ->getJson("/api/v1/meeting-rooms/{$roomId}/signals?since=0", ['X-Meeting-Token' => $token])
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '240');

        // The general endpoint stays throttled.
        $this->actingAs($organizer)
            ->getJson('/api/v1/profile')
            ->assertStatus(429);
    }

    public function test_meeting_room_route_without_a_dedicated_limiter_keeps_the_general_api_cap(): void
    {
        // Simulate a future meeting-room route that forgets a dedicated
        // throttle. It must fall back to the standard 60/minute API limiter,
        // not inherit the signalling/presence exemption.
        Route::middleware(['api', 'auth:sanctum'])
            ->get('api/v1/meeting-rooms/test-only/no-dedicated-limiter', fn () => response()->json(['ok' => true]))
            ->name('api.v1.meeting-rooms.test-only.no-dedicated-limiter');

        $user = User::factory()->entrepreneur()->create();

        for ($i = 1; $i <= 60; $i++) {
            $this->actingAs($user)
                ->getJson('/api/v1/meeting-rooms/test-only/no-dedicated-limiter')
                ->assertOk();
        }

        $this->actingAs($user)
            ->getJson('/api/v1/meeting-rooms/test-only/no-dedicated-limiter')
            ->assertStatus(429);
    }

    /**
     * @return array{0: User, 1: string, 2: string}
     */
    private function startedRoom(): array
    {
        $organizer = User::factory()->entrepreneur()->create();
        $invitee = User::factory()->investor()->create();

        $meeting = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'title' => 'Rate limit test room',
            'meeting_type' => MeetingType::Virtual,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
        ]);

        $meeting->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Accepted,
        ]);

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/start")
            ->assertCreated();

        $join = $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/room/join")
            ->assertOk();

        return [
            $organizer->fresh(),
            (string) $join->json('data.room.id'),
            (string) $join->json('data.session.token'),
        ];
    }
}
