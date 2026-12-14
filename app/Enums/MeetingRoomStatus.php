<?php

namespace App\Enums;

enum MeetingRoomStatus: string
{
    case Active = 'active';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Ended => 'Ended',
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Ended;
    }
}
