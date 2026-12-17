<?php

namespace Tests\Feature;

use App\Enums\MeetingInvitationStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminders_are_sent_to_the_organizer_and_accepted_participants_only(): void
    {
        [$meeting, $accepted, $pending, $declined] = $this->meetingWithResponses();

        $this->artisan('meetings:send-reminders')
            ->expectsOutputToContain('sent 2 reminder(s)')
            ->assertExitCode(0);

        $organizer = $meeting->organizer;

        $this->assertSame(1, $organizer->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(1, $accepted->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(0, $pending->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(0, $declined->userNotifications()->where('type', 'meeting_reminder')->count());

        // Running the scheduler repeatedly must not duplicate reminders.
        $this->artisan('meetings:send-reminders')
            ->expectsOutputToContain('sent 0 reminder(s)')
            ->assertExitCode(0);

        $this->assertSame(1, $organizer->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(1, $accepted->userNotifications()->where('type', 'meeting_reminder')->count());
    }

    public function test_rescheduling_allows_a_fresh_reminder_without_duplicating_the_old_one(): void
    {
        [$meeting, $accepted] = $this->meetingWithResponses();

        $this->artisan('meetings:send-reminders')->assertExitCode(0);
        $this->assertSame(1, $accepted->userNotifications()->where('type', 'meeting_reminder')->count());

        $meeting->forceFill([
            'starts_at' => now()->addMinutes(45),
            'ends_at' => now()->addMinutes(105),
        ])->save();

        $this->artisan('meetings:send-reminders')->assertExitCode(0);

        $this->assertSame(2, $accepted->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(2, $meeting->organizer->userNotifications()->where('type', 'meeting_reminder')->count());
    }

    public function test_reminders_skip_cancelled_completed_and_far_future_meetings(): void
    {
        $organizer = User::factory()->entrepreneur()->create();
        $participant = User::factory()->investor()->create();

        $cancelled = Meeting::factory()->cancelled()->create([
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addMinutes(90),
        ]);
        $completed = Meeting::factory()->completed()->create([
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addMinutes(90),
        ]);
        $future = Meeting::factory()->create([
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addHours(3),
            'ends_at' => now()->addHours(4),
        ]);

        foreach ([$cancelled, $completed, $future] as $meeting) {
            $meeting->participants()->create([
                'user_id' => $participant->id,
                'invitation_status' => MeetingInvitationStatus::Accepted,
            ]);
        }

        $this->artisan('meetings:send-reminders')->assertExitCode(0);

        $this->assertSame(0, $organizer->userNotifications()->where('type', 'meeting_reminder')->count());
        $this->assertSame(0, $participant->userNotifications()->where('type', 'meeting_reminder')->count());
    }

    /**
     * @return array{0: Meeting, 1: User, 2: User, 3: User}
     */
    private function meetingWithResponses(): array
    {
        $meeting = Meeting::factory()->create([
            'starts_at' => now()->addMinutes(30),
            'ends_at' => now()->addMinutes(90),
        ]);

        $accepted = User::factory()->investor()->create();
        $pending = User::factory()->investor()->create();
        $declined = User::factory()->investor()->create();

        $meeting->participants()->createMany([
            [
                'user_id' => $accepted->id,
                'invitation_status' => MeetingInvitationStatus::Accepted,
            ],
            [
                'user_id' => $pending->id,
                'invitation_status' => MeetingInvitationStatus::Pending,
            ],
            [
                'user_id' => $declined->id,
                'invitation_status' => MeetingInvitationStatus::Declined,
            ],
        ]);

        return [$meeting->refresh(), $accepted, $pending, $declined];
    }
}
