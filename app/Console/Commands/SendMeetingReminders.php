<?php

namespace App\Console\Commands;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Services\MeetingReminderService;
use Illuminate\Console\Command;

class SendMeetingReminders extends Command
{
    /**
     * @var string
     */
    protected $signature = 'meetings:send-reminders {--minutes=60 : How far ahead to look for upcoming meetings}';

    /**
     * @var string
     */
    protected $description = 'Send in-app reminders for upcoming scheduled meetings';

    public function handle(MeetingReminderService $reminders): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $now = now();
        $sent = 0;
        $meetings = 0;

        Meeting::query()
            ->where('status', MeetingStatus::Scheduled)
            ->whereBetween('starts_at', [$now, $now->copy()->addMinutes($minutes)])
            ->with(['organizer', 'participants.user'])
            ->orderBy('starts_at')
            ->chunkById(100, function ($chunk) use ($reminders, &$sent, &$meetings): void {
                foreach ($chunk as $meeting) {
                    $sent += $reminders->send($meeting);
                    $meetings++;
                }
            });

        $this->info("Processed {$meetings} meeting(s) and sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
