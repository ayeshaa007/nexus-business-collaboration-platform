<?php

namespace App\Enums;

enum DocumentSharePermission: string
{
    case View = 'view';
    case Download = 'download';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $permission): string => $permission->value, self::cases());
    }

    public function allowsDownload(): bool
    {
        return $this === self::Download;
    }
}
