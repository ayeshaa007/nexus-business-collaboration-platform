<?php

namespace Tests\Feature;

use App\Enums\MeetingActivityAction;
use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingStatus;
use App\Models\Deal;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_meeting_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/meetings')->assertUnauthorized();
        $this->postJson('/api/v1/meetings', [])->assertUnauthorized();
        $this->getJson('/api/v1/meetings/anything')->assertUnauthorized();
        $this->patchJson('/api/v1/meetings/anything', [])->assertUnauthorized();
        $this->patchJson('/api/v1/meetings/anything/cancel', [])->assertUnauthorized();
        $this->patchJson('/api/v1/meetings/anything/complete', [])->assertUnauthorized();
        $this->getJson('/api/v1/meetings/anything/participants')->assertUnauthorized();
        $this->postJson('/api/v1/meetings/anything/participants', [])->assertUnauthorized();
        $this->getJson('/api/v1/meetings/anything/activity')->assertUnauthorized();
        $this->getJson('/api/v1/meeting-invitations')->assertUnauthorized();
        $this->patchJson('/api/v1/meetings/anything/invitation', [])->assertUnauthorized();
    }

    public function test_organizer_can_create_a_meeting_with_multiple_participants(): void
    {
        $organizer = User::factory()->entrepreneur()->create();
        $first = User::factory()->investor()->create();
        $second = User::factory()->investor()->create();

        $response = $this->actingAs($organizer)->postJson('/api/v1/meetings', $this->payload($first, [
            'participantIds' => [$first->public_id, $second->public_id],
            'title' => 'Series A intro call',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Series A intro call')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.timezone', 'UTC')
            ->assertJsonPath('data.isOrganizer', true)
            ->assertJsonPath('data.participantCount', 2)
            ->assertJsonCount(2, 'data.participants');

        $meeting = Meeting::query()->firstOrFail();

        $this->assertSame(2, $meeting->participants()->count());
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $first->id,
            'invitation_status' => MeetingInvitationStatus::Pending->value,
        ]);
        $this->assertDatabaseHas('meeting_activities', [
            'meeting_id' => $meeting->id,
            'actor_id' => $organizer->id,
            'action' => MeetingActivityAction::Created->value,
        ]);
        $this->assertSame(
            2,
            $meeting->activities()->where('action', MeetingActivityAction::ParticipantInvited->value)->count(),
        );
        $this->assertSame(1, $first->userNotifications()->where('type', 'meeting_invited')->count());
        $this->assertSame(1, $second->userNotifications()->where('type', 'meeting_invited')->count());
        $this->assertSame(0, $organizer->userNotifications()->where('type', 'meeting_invited')->count());
    }

    public function test_duplicate_participant_ids_are_deduplicated(): void
    {
        [$organizer, $invitee] = $this->parties();

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, [
                'participantIds' => [$invitee->public_id, $invitee->public_id],
            ]))
            ->assertCreated();

        $meeting = Meeting::query()->firstOrFail();

        $this->assertSame(1, $meeting->participants()->count());
    }

    public function test_invalid_participant_roles_and_self_invitations_are_rejected(): void
    {
        $organizer = User::factory()->entrepreneur()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $adminResponse = $this->actingAs($organizer)->postJson('/api/v1/meetings', $this->payload($admin, [
            'participantIds' => [$admin->public_id],
        ]));

        $adminResponse->assertUnprocessable()->assertJsonValidationErrors('participantIds');

        $selfResponse = $this->actingAs($organizer)->postJson('/api/v1/meetings', $this->payload($organizer, [
            'participantIds' => [$organizer->public_id],
        ]));

        $selfResponse->assertUnprocessable()->assertJsonValidationErrors('participantIds');

        $this->assertDatabaseCount('meetings', 0);
    }

    public function test_administrators_cannot_organize_meetings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $invitee = User::factory()->investor()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/meetings', $this->payload($invitee))
            ->assertForbidden();
    }

    public function test_invalid_time_ranges_timezones_and_past_scheduling_are_rejected(): void
    {
        [$organizer, $invitee] = $this->parties();
        $start = now()->addDays(3)->setTime(10, 0);

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, [
                'startsAt' => $start->format('Y-m-d\TH:i'),
                'endsAt' => $start->copy()->subHour()->format('Y-m-d\TH:i'),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('endsAt');

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, [
                'timezone' => 'Not/AZone',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('timezone');

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, [
                'startsAt' => now()->subDays(2)->format('Y-m-d\TH:i'),
                'endsAt' => now()->subDays(2)->addHour()->format('Y-m-d\TH:i'),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('startsAt');

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, [
                'meetingType' => 'in_person',
                'location' => '   ',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');

        $this->assertDatabaseCount('meetings', 0);
    }

    public function test_deal_meetings_require_every_participant_to_belong_to_the_deal(): void
    {
        [$organizer, $dealParticipant] = $this->parties();
        $outsider = User::factory()->investor()->create();

        $deal = Deal::factory()->create([
            'entrepreneur_id' => $organizer->id,
            'investor_id' => $dealParticipant->id,
            'initiated_by_id' => $organizer->id,
        ]);

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($outsider, [
                'dealId' => $deal->public_id,
                'participantIds' => [$outsider->public_id],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participantIds');

        $this->actingAs($outsider)
            ->postJson('/api/v1/meetings', $this->payload($dealParticipant, [
                'dealId' => $deal->public_id,
                'participantIds' => [$dealParticipant->public_id],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dealId');

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($dealParticipant, [
                'dealId' => $deal->public_id,
                'participantIds' => [$dealParticipant->public_id],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.deal.id', $deal->public_id);

        $this->assertDatabaseHas('meetings', [
            'organizer_id' => $organizer->id,
            'deal_id' => $deal->id,
        ]);
    }

    public function test_only_participants_can_view_a_meeting_and_admins_are_excluded(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $outsider = User::factory()->investor()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($organizer)->getJson("/api/v1/meetings/{$meeting->public_id}")
            ->assertOk()
            ->assertJsonPath('data.id', $meeting->public_id);

        $this->actingAs($invitee)->getJson("/api/v1/meetings/{$meeting->public_id}")
            ->assertOk()
            ->assertJsonPath('data.viewerInvitation.status', 'pending');

        $this->actingAs($outsider)->getJson("/api/v1/meetings/{$meeting->public_id}")
            ->assertForbidden();

        $this->actingAs($admin)->getJson("/api/v1/meetings/{$meeting->public_id}")
            ->assertForbidden();
    }

    public function test_only_the_organizer_can_update_or_reschedule_a_meeting(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}", ['title' => 'Hijacked'])
            ->assertForbidden();

        $newStart = now()->addDays(5)->setTime(14, 0);
        $newEnd = $newStart->copy()->addMinutes(90);

        $response = $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}", [
                'title' => 'Updated title',
                'startsAt' => $newStart->format('Y-m-d\TH:i'),
                'endsAt' => $newEnd->format('Y-m-d\TH:i'),
                'timezone' => 'UTC',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.title', 'Updated title')
            ->assertJsonPath('data.timezone', 'UTC');

        $meeting->refresh();

        $this->assertSame(14, $meeting->starts_at->hour);
        $this->assertSame(15, $meeting->ends_at->hour);
        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::Rescheduled->value)->count(),
        );
        $this->assertSame(1, $invitee->userNotifications()->where('type', 'meeting_rescheduled')->count());
        $this->assertSame(0, $organizer->userNotifications()->where('type', 'meeting_rescheduled')->count());
    }

    public function test_updating_minor_details_records_details_activity_without_reschedule_notification(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}", ['description' => 'New description'])
            ->assertOk()
            ->assertJsonPath('data.description', 'New description');

        $this->assertDatabaseHas('meeting_activities', [
            'meeting_id' => $meeting->id,
            'action' => MeetingActivityAction::DetailsUpdated->value,
        ]);
        $this->assertSame(0, $invitee->userNotifications()->where('type', 'meeting_rescheduled')->count());
    }

    public function test_participants_can_accept_or_decline_their_own_invitation(): void
    {
        [$organizer, $first, $second, $meeting] = $this->meetingWithTwoInvitees();

        $this->actingAs($first)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.viewerInvitation.status', 'accepted');

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $first->id,
            'invitation_status' => MeetingInvitationStatus::Accepted->value,
        ]);
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $second->id,
            'invitation_status' => MeetingInvitationStatus::Pending->value,
        ]);
        $this->assertSame(1, $organizer->userNotifications()->where('type', 'meeting_invitation_accepted')->count());

        $this->actingAs($second)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'declined'])
            ->assertOk()
            ->assertJsonPath('data.viewerInvitation.status', 'declined');

        $this->assertSame(1, $organizer->userNotifications()->where('type', 'meeting_invitation_declined')->count());
    }

    public function test_duplicate_and_conflicting_invitation_responses_are_handled(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'accepted'])
            ->assertOk();

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'accepted'])
            ->assertOk();

        $this->assertSame(
            1,
            $meeting->activities()->where('action', MeetingActivityAction::InvitationAccepted->value)->count(),
        );
        $this->assertSame(1, $organizer->userNotifications()->where('type', 'meeting_invitation_accepted')->count());

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'declined'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_the_organizer_cannot_respond_to_a_participant_invitation(): void
    {
        [$organizer, , $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'accepted'])
            ->assertForbidden();
    }

    public function test_cancelled_meetings_cannot_be_responded_to_and_cannot_be_reactivated(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/cancel", ['reason' => 'Conflict'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellationReason', 'Conflict');

        $meeting->refresh();
        $this->assertNotNull($meeting->cancelled_at);
        $this->assertSame(1, $invitee->userNotifications()->where('type', 'meeting_cancelled')->count());

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/invitation", ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/complete")
            ->assertForbidden();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/cancel")
            ->assertForbidden();
    }

    public function test_only_the_organizer_can_cancel_a_meeting(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/cancel")
            ->assertForbidden();

        $this->assertSame(MeetingStatus::Scheduled, $meeting->refresh()->status);
    }

    public function test_the_organizer_can_complete_a_meeting_and_it_stays_terminal(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();

        $this->actingAs($invitee)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/complete")
            ->assertForbidden();

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $meeting->refresh();
        $this->assertNotNull($meeting->completed_at);
        $this->assertSame(1, $invitee->userNotifications()->where('type', 'meeting_completed')->count());

        $this->actingAs($organizer)
            ->patchJson("/api/v1/meetings/{$meeting->public_id}/cancel")
            ->assertForbidden();
    }

    public function test_organizer_can_add_and_remove_participants(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $addition = User::factory()->investor()->create();
        $outsider = User::factory()->investor()->create();

        $this->actingAs($outsider)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/participants", [
                'participantIds' => [$addition->public_id],
            ])
            ->assertForbidden();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/participants", [
                'participantIds' => [$addition->public_id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.participantCount', 2);

        $this->assertSame(1, $addition->userNotifications()->where('type', 'meeting_invited')->count());
        $this->assertDatabaseHas('meeting_activities', [
            'meeting_id' => $meeting->id,
            'action' => MeetingActivityAction::ParticipantInvited->value,
        ]);

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/participants", [
                'participantIds' => [$addition->public_id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participantIds');

        $this->actingAs($organizer)
            ->deleteJson("/api/v1/meetings/{$meeting->public_id}/participants/{$addition->public_id}")
            ->assertOk()
            ->assertJsonPath('data.participantCount', 1);

        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $addition->id,
        ]);
        $this->assertDatabaseHas('meeting_activities', [
            'meeting_id' => $meeting->id,
            'action' => MeetingActivityAction::ParticipantRemoved->value,
        ]);
    }

    public function test_participants_cannot_be_added_to_terminal_meetings(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $addition = User::factory()->investor()->create();

        $meeting->forceFill(['status' => MeetingStatus::Cancelled, 'cancelled_at' => now()])->save();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$meeting->public_id}/participants", [
                'participantIds' => [$addition->public_id],
            ])
            ->assertForbidden();
    }

    public function test_meeting_list_supports_filters_and_pagination(): void
    {
        [$organizer, $invitee] = $this->parties();
        $outsider = User::factory()->investor()->create();

        $deal = Deal::factory()->create([
            'entrepreneur_id' => $organizer->id,
            'investor_id' => $invitee->id,
            'initiated_by_id' => $organizer->id,
        ]);

        $first = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'title' => 'Alpha planning',
            'status' => MeetingStatus::Scheduled,
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHour(),
        ]);
        $first->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Pending,
        ]);

        $second = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'title' => 'Beta due diligence',
            'status' => MeetingStatus::Completed,
            'completed_at' => now(),
            'starts_at' => now()->addDays(4),
            'ends_at' => now()->addDays(4)->addHour(),
        ]);
        $second->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Accepted,
        ]);

        $third = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'deal_id' => $deal->id,
            'title' => 'Gamma deal sync',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(5)->addHour(),
        ]);
        $third->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Pending,
        ]);

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?status=scheduled')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?search=due%20diligence')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->public_id);

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?organizer=me')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?participant='.$invitee->public_id)
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?dealId='.$deal->public_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $third->public_id);

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?from='.now()->addDays(4)->toDateString().'&to='.now()->addDays(5)->toDateString())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?upcoming=true&status=scheduled')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?upcoming=1&status=scheduled')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?upcoming=maybe')
            ->assertUnprocessable();

        $this->actingAs($organizer)
            ->getJson('/api/v1/meetings?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.pagination.lastPage', 2);

        $this->actingAs($outsider)
            ->getJson('/api/v1/meetings')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_invitation_list_only_contains_the_viewers_pending_scheduled_invitations(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $otherInvitee = User::factory()->entrepreneur()->create();

        $other = Meeting::factory()->create(['organizer_id' => $organizer->id]);
        $other->participants()->create([
            'user_id' => $otherInvitee->id,
            'invitation_status' => MeetingInvitationStatus::Pending,
        ]);

        $this->actingAs($invitee)
            ->getJson('/api/v1/meeting-invitations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $meeting->public_id);

        $meeting->participants()
            ->where('user_id', $invitee->id)
            ->update(['invitation_status' => MeetingInvitationStatus::Accepted->value]);

        $this->actingAs($invitee)
            ->getJson('/api/v1/meeting-invitations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_meeting_activity_is_visible_only_to_participants(): void
    {
        [$organizer, $invitee, $meeting] = $this->meetingWithInvitee();
        $outsider = User::factory()->investor()->create();

        $this->actingAs($invitee)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/activity")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->actingAs($outsider)
            ->getJson("/api/v1/meetings/{$meeting->public_id}/activity")
            ->assertForbidden();
    }

    public function test_meeting_times_are_stored_in_utc_and_serialized_with_timezone_information(): void
    {
        [$organizer, $invitee] = $this->parties();

        $response = $this->actingAs($organizer)->postJson('/api/v1/meetings', $this->payload($invitee, [
            'startsAt' => '2027-07-15T09:00',
            'endsAt' => '2027-07-15T10:00',
            'timezone' => 'America/New_York',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.timezone', 'America/New_York');

        $meeting = Meeting::query()->firstOrFail();

        // New York is UTC-4 in July.
        $this->assertSame('2027-07-15 13:00:00', $meeting->starts_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('+00:00', $response->json('data.startsAt'));

        $winter = $this->actingAs($organizer)->postJson('/api/v1/meetings', $this->payload($invitee, [
            'startsAt' => '2027-01-15T09:00',
            'endsAt' => '2027-01-15T10:00',
            'timezone' => 'America/New_York',
        ]));

        $winter->assertCreated();
        $winterMeeting = Meeting::query()->orderByDesc('id')->firstOrFail();

        // New York is UTC-5 in January.
        $this->assertSame('2027-01-15 14:00:00', $winterMeeting->starts_at->format('Y-m-d H:i:s'));
    }

    public function test_pending_invitation_limit_caps_repeated_invitations_to_one_recipient(): void
    {
        config()->set('meeting.pending_invitation_limit_per_recipient', 2);
        config()->set('meeting.invitation_max_per_recipient', 10);

        [$organizer, $invitee] = $this->parties();
        $other = User::factory()->investor()->create();

        foreach (range(1, 2) as $index) {
            $this->actingAs($organizer)
                ->postJson('/api/v1/meetings', $this->payload($invitee, [
                    'title' => 'Meeting '.$index,
                ]))
                ->assertCreated();
        }

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, ['title' => 'One too many']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participantIds');

        $this->assertDatabaseCount('meetings', 2);

        // Another recipient is unaffected.
        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($other))
            ->assertCreated();
    }

    public function test_pending_invitation_limit_also_applies_when_adding_participants(): void
    {
        config()->set('meeting.pending_invitation_limit_per_recipient', 1);
        config()->set('meeting.invitation_max_per_recipient', 10);

        [$organizer, $blocked] = $this->parties();
        $other = User::factory()->investor()->create();

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($blocked, ['title' => 'Existing invite']))
            ->assertCreated();

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($other, ['title' => 'Second meeting']))
            ->assertCreated();

        $secondMeeting = Meeting::query()->where('title', 'Second meeting')->firstOrFail();

        $this->actingAs($organizer)
            ->postJson("/api/v1/meetings/{$secondMeeting->public_id}/participants", [
                'participantIds' => [$blocked->public_id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('participantIds');

        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $secondMeeting->id,
            'user_id' => $blocked->id,
        ]);
    }

    public function test_meeting_invitation_rate_limit_is_scoped_to_organizer_and_recipient(): void
    {
        config()->set('meeting.invitation_max_per_recipient', 2);
        config()->set('meeting.invitation_window_minutes', 60);
        config()->set('meeting.pending_invitation_limit_per_recipient', 10);

        [$organizer, $invitee] = $this->parties();
        $other = User::factory()->investor()->create();

        foreach (range(1, 2) as $index) {
            $this->actingAs($organizer)
                ->postJson('/api/v1/meetings', $this->payload($invitee, [
                    'title' => 'Invite '.$index,
                ]))
                ->assertCreated();
        }

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, ['title' => 'Too fast']))
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseCount('meetings', 2);

        // A different recipient still has their own allowance.
        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($other))
            ->assertCreated();

        $this->travel(61)->minutes();

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee, ['title' => 'After the window']))
            ->assertCreated();
    }

    public function test_meeting_creation_rolls_back_when_notification_delivery_fails(): void
    {
        [$organizer, $invitee] = $this->parties();

        $this->mock(MeetingNotificationService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('invited')->andThrow(new RuntimeException('Notification failure'));
        });

        $this->actingAs($organizer)
            ->postJson('/api/v1/meetings', $this->payload($invitee))
            ->assertStatus(500);

        $this->assertDatabaseCount('meetings', 0);
        $this->assertDatabaseCount('meeting_participants', 0);
        $this->assertDatabaseCount('meeting_activities', 0);
        $this->assertDatabaseCount('user_notifications', 0);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function parties(): array
    {
        return [
            User::factory()->entrepreneur()->create(),
            User::factory()->investor()->create(),
        ];
    }

    /**
     * @return array{0: User, 1: User, 2: Meeting}
     */
    private function meetingWithInvitee(): array
    {
        [$organizer, $invitee] = $this->parties();

        $meeting = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addDays(3)->setTime(10, 0),
            'ends_at' => now()->addDays(3)->setTime(11, 0),
        ]);

        $meeting->participants()->create([
            'user_id' => $invitee->id,
            'invitation_status' => MeetingInvitationStatus::Pending,
        ]);

        return [$organizer, $invitee, $meeting->refresh()];
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: Meeting}
     */
    private function meetingWithTwoInvitees(): array
    {
        [$organizer, $first] = $this->parties();
        $second = User::factory()->investor()->create();

        $meeting = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addDays(3)->setTime(10, 0),
            'ends_at' => now()->addDays(3)->setTime(11, 0),
        ]);

        foreach ([$first, $second] as $invitee) {
            $meeting->participants()->create([
                'user_id' => $invitee->id,
                'invitation_status' => MeetingInvitationStatus::Pending,
            ]);
        }

        return [$organizer, $first, $second, $meeting->refresh()];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $invitee, array $overrides = []): array
    {
        $start = now()->addDays(3)->setTime(10, 0);

        return array_merge([
            'title' => 'Intro meeting',
            'description' => 'Meet to discuss the opportunity.',
            'agenda' => 'Introductions and next steps.',
            'startsAt' => $start->format('Y-m-d\TH:i'),
            'endsAt' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'timezone' => 'UTC',
            'meetingType' => 'virtual',
            'location' => null,
            'participantIds' => [$invitee->public_id],
        ], $overrides);
    }
}
