<?php

namespace App\Enums;

enum MeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Completed and cancelled meetings are terminal and cannot be reactivated.
     */
    public function isTerminal(): bool
    {
        return $this !== self::Scheduled;
    }

    /**
     * The explicit, server-enforced lifecycle graph for a meeting.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Scheduled => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function allows(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
