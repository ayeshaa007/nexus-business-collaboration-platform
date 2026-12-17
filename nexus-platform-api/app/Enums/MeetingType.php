<?php

namespace App\Enums;

enum MeetingType: string
{
    case Virtual = 'virtual';
    case InPerson = 'in_person';
    case Phone = 'phone';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Virtual => 'Virtual',
            self::InPerson => 'In person',
            self::Phone => 'Phone',
            self::Other => 'Other',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}
