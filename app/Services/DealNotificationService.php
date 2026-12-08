<?php

namespace App\Services;

use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\Document;
use App\Models\User;
use App\Models\UserNotification;

class DealNotificationService
{
    public function proposed(Deal $deal, User $actor): void
    {
        $recipient = $this->counterpart($deal, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'deal_proposed',
            title: 'New deal proposal',
            message: "{$actor->name} proposed a deal: {$deal->title}.",
            deal: $deal,
            event: 'proposed',
            data: ['status' => $deal->status->value],
        );
    }

    public function statusChanged(Deal $deal, User $actor, DealStatus $from, DealStatus $to): void
    {
        $recipient = $this->counterpart($deal, $actor);

        if ($recipient === null) {
            return;
        }

        [$type, $title, $message] = match ($to) {
            DealStatus::Accepted => [
                'deal_accepted',
                'Deal accepted',
                "{$actor->name} accepted the deal \"{$deal->title}\".",
            ],
            DealStatus::Rejected => [
                'deal_rejected',
                'Deal rejected',
                "{$actor->name} rejected the deal \"{$deal->title}\".",
            ],
            DealStatus::Closed => [
                'deal_closed',
                'Deal closed',
                "{$actor->name} closed the deal \"{$deal->title}\".",
            ],
            default => [
                'deal_status_updated',
                'Deal status updated',
                "{$actor->name} moved \"{$deal->title}\" to {$to->label()}.",
            ],
        };

        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: $type,
            title: $title,
            message: $message,
            deal: $deal,
            event: 'status:'.$to->value,
            data: [
                'status' => $to->value,
                'previousStatus' => $from->value,
            ],
        );
    }

    public function documentLinked(Deal $deal, Document $document, User $actor): void
    {
        $recipient = $this->counterpart($deal, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            recipient: $recipient,
            actor: $actor,
            type: 'deal_document_linked',
            title: 'Document linked to deal',
            message: "{$actor->name} linked \"{$document->original_name}\" to \"{$deal->title}\".",
            deal: $deal,
            event: 'document:'.$document->public_id,
            data: [
                'status' => $deal->status->value,
                'documentId' => $document->public_id,
                'documentName' => $document->original_name,
            ],
        );
    }

    private function counterpart(Deal $deal, User $actor): ?User
    {
        $deal->loadMissing(['entrepreneur', 'investor']);

        if ($deal->entrepreneur_id === $actor->id) {
            return $deal->investor;
        }

        if ($deal->investor_id === $actor->id) {
            return $deal->entrepreneur;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(
        User $recipient,
        User $actor,
        string $type,
        string $title,
        string $message,
        Deal $deal,
        string $event,
        array $data,
    ): void {
        $dedupeKey = "deal:{$deal->public_id}:{$event}:{$recipient->id}";

        UserNotification::query()->firstOrCreate(
            [
                'user_id' => $recipient->id,
                'dedupe_key' => $dedupeKey,
            ],
            [
                'actor_id' => $actor->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => array_merge([
                    'dealId' => $deal->public_id,
                    'dealTitle' => $deal->title,
                    'actorId' => $actor->public_id,
                    'actorRole' => $actor->role->value,
                ], $data),
            ],
        );
    }
}
