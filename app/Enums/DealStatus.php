<?php

namespace App\Enums;

enum DealStatus: string
{
    case Proposed = 'proposed';
    case UnderDiscussion = 'under_discussion';
    case DueDiligence = 'due_diligence';
    case Negotiation = 'negotiation';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposed',
            self::UnderDiscussion => 'Under Discussion',
            self::DueDiligence => 'Due Diligence',
            self::Negotiation => 'Negotiation',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Closed => 'Closed',
        };
    }

    /**
     * Terminal deals are immutable and can never return to an active state.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Closed], true);
    }

    /**
     * The explicit, server-enforced lifecycle graph for a deal.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Proposed => [
                self::UnderDiscussion,
                self::DueDiligence,
                self::Negotiation,
                self::Accepted,
                self::Rejected,
            ],
            self::UnderDiscussion => [
                self::DueDiligence,
                self::Negotiation,
                self::Accepted,
                self::Rejected,
            ],
            self::DueDiligence => [
                self::Negotiation,
                self::Accepted,
                self::Rejected,
            ],
            self::Negotiation => [
                self::Accepted,
                self::Rejected,
            ],
            self::Accepted => [self::Closed],
            self::Rejected, self::Closed => [],
        };
    }

    public function allows(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
