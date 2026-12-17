<?php

namespace App\Services;

use App\Enums\DealActivityAction;
use App\Models\Deal;
use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DealDocumentService
{
    public function __construct(
        private readonly DealActivityService $activity,
        private readonly DealNotificationService $notifications,
    ) {}

    /**
     * Link an existing, already-authorized document to a deal.
     *
     * @return array{0: Document, 1: bool} The document and whether a new link was created.
     */
    public function link(Deal $deal, Document $document, User $actor): array
    {
        return DB::transaction(function () use ($deal, $document, $actor): array {
            /** @var Deal $locked */
            $locked = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'documentId' => 'Documents cannot be linked to a rejected or closed deal.',
                ]);
            }

            $alreadyLinked = $locked->documents()
                ->where('documents.id', $document->id)
                ->exists();

            if ($alreadyLinked) {
                return [$document, false];
            }

            $locked->documents()->attach($document->id, [
                'linked_by_user_id' => $actor->id,
            ]);

            $this->activity->log(
                $locked,
                $actor,
                DealActivityAction::DocumentLinked,
                [],
                [],
                [
                    'documentId' => $document->public_id,
                    'documentName' => $document->original_name,
                    'linkedBy' => $actor->public_id,
                ],
            );

            $this->notifications->documentLinked($locked, $document, $actor);

            return [$document, true];
        });
    }

    public function unlink(Deal $deal, Document $document, User $actor): void
    {
        DB::transaction(function () use ($deal, $document, $actor): void {
            /** @var Deal $locked */
            $locked = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'documentId' => 'Documents cannot be unlinked from a rejected or closed deal.',
                ]);
            }

            $linked = $locked->documents()
                ->where('documents.id', $document->id)
                ->first();

            if ($linked === null) {
                abort(404);
            }

            if (! $document->isOwnedBy($actor)
                && (int) $linked->pivot->linked_by_user_id !== $actor->id) {
                throw new AuthorizationException(
                    'Only the document owner or the participant who linked it can unlink this document.',
                );
            }

            $locked->documents()->detach($document->id);

            $this->activity->log(
                $locked,
                $actor,
                DealActivityAction::DocumentUnlinked,
                [],
                [],
                [
                    'documentId' => $document->public_id,
                    'documentName' => $document->original_name,
                ],
            );
        });
    }
}
