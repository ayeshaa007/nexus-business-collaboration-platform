<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class MeetingSchedule
{
    /**
     * Convert a wall-clock value in the organizer's IANA timezone to UTC.
     *
     * Values that already carry an offset (for example a browser ISO string)
     * keep their instant; values without an offset are interpreted in the
     * supplied timezone. This keeps daylight-saving transitions correct.
     */
    public static function toUtc(string|DateTimeInterface $value, string $timezone): CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::createFromInterface($value)->utc();
        }

        return CarbonImmutable::parse($value, $timezone)->utc();
    }
}
