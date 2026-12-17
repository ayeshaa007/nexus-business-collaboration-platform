<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Deal;
use App\Models\Document;
use App\Models\User;

class DealPolicy
{
    public function view(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function create(User $viewer): bool
    {
        return $viewer->hasRole(UserRole::Entrepreneur, UserRole::Investor);
    }

    public function update(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    public function transition(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    public function viewActivity(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function viewDocuments(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer);
    }

    public function linkDocument(User $viewer, Deal $deal): bool
    {
        return $deal->isParticipant($viewer) && $deal->isActive();
    }

    /**
     * A participant may only unlink a document they own or one they linked
     * themselves. Without the document argument the check reports whether the
     * viewer can unlink any document from the deal.
     */
    public function unlinkDocument(User $viewer, Deal $deal, ?Document $document = null): bool
    {
        if (! $deal->isParticipant($viewer) || ! $deal->isActive()) {
            return false;
        }

        if ($document === null || $document->isOwnedBy($viewer)) {
            return true;
        }

        $pivot = $document->getRelation('pivot');

        if ($pivot !== null) {
            return (int) $pivot->linked_by_user_id === $viewer->id;
        }

        $linkedBy = $deal->documents()
            ->where('documents.id', $document->id)
            ->value('deal_documents.linked_by_user_id');

        return $linkedBy !== null && (int) $linkedBy === $viewer->id;
    }
}
