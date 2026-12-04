<?php

namespace App\Enums;

enum DocumentActivityAction: string
{
    case Uploaded = 'uploaded';
    case Shared = 'shared';
    case Viewed = 'viewed';
    case Downloaded = 'downloaded';
    case ShareRevoked = 'share_revoked';
    case Deleted = 'deleted';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $action): string => $action->value, self::cases());
    }
}
