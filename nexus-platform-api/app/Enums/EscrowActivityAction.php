<?php

namespace App\Enums;

enum EscrowActivityAction: string
{
    case Created = 'created';
    case Funded = 'funded';
    case ReleaseRequested = 'release_requested';
    case Released = 'released';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Escrow created',
            self::Funded => 'Escrow funded',
            self::ReleaseRequested => 'Release requested',
            self::Released => 'Escrow released',
            self::Refunded => 'Escrow refunded',
            self::Cancelled => 'Escrow cancelled',
        };
    }
}
