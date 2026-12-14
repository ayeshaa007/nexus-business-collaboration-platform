<?php

namespace App\Enums;

enum EscrowStatus: string
{
    case Pending = 'pending';
    case Funded = 'funded';
    case ReleaseRequested = 'release_requested';
    case Released = 'released';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending funding',
            self::Funded => 'Funded',
            self::ReleaseRequested => 'Release requested',
            self::Released => 'Released',
            self::Refunded => 'Refunded',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Terminal escrows can never move again, so release/refund cannot repeat.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Released, self::Refunded, self::Cancelled], true);
    }

    public function isFunded(): bool
    {
        return in_array($this, [self::Funded, self::ReleaseRequested], true);
    }

    /**
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Funded, self::Cancelled],
            self::Funded => [self::ReleaseRequested, self::Refunded],
            self::ReleaseRequested => [self::Released, self::Refunded],
            self::Released, self::Refunded, self::Cancelled => [],
        };
    }

    public function allows(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
