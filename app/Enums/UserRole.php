<?php

namespace App\Enums;

enum UserRole: string
{
    case Entrepreneur = 'entrepreneur';
    case Investor = 'investor';
    case Admin = 'admin';

    /**
     * Roles that may be chosen during public registration.
     *
     * @return array<int, self>
     */
    public static function publiclyAssignable(): array
    {
        return [self::Entrepreneur, self::Investor];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
