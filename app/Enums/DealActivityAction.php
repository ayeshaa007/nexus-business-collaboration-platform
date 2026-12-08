<?php

namespace App\Enums;

enum DealActivityAction: string
{
    case Created = 'created';
    case StatusChanged = 'status_changed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case DetailsUpdated = 'details_updated';
    case DocumentLinked = 'document_linked';
    case DocumentUnlinked = 'document_unlinked';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Deal created',
            self::StatusChanged => 'Status changed',
            self::Accepted => 'Deal accepted',
            self::Rejected => 'Deal rejected',
            self::Closed => 'Deal closed',
            self::DetailsUpdated => 'Deal details updated',
            self::DocumentLinked => 'Document linked',
            self::DocumentUnlinked => 'Document unlinked',
        };
    }
}
