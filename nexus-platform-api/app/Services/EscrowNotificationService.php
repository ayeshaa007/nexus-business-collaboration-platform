<?php

namespace App\Services;

use App\Models\DealEscrow;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Money;

class EscrowNotificationService
{
    public function funded(DealEscrow $escrow, User $actor): void
    {
        $recipient = $this->counterpart($escrow, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            escrow: $escrow,
            recipient: $recipient,
            actor: $actor,
            type: 'escrow_funded',
            event: 'funded',
            title: 'Escrow funded',
            message: "{$actor->name} funded the simulated escrow for \"{$escrow->deal->title}\".",
        );
    }

    public function releaseRequested(DealEscrow $escrow, User $actor): void
    {
        $recipient = $this->counterpart($escrow, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            escrow: $escrow,
            recipient: $recipient,
            actor: $actor,
            type: 'escrow_release_requested',
            event: 'release_requested',
            title: 'Escrow release requested',
            message: "{$actor->name} requested the release of the simulated escrow for \"{$escrow->deal->title}\".",
        );
    }

    public function released(DealEscrow $escrow, User $actor): void
    {
        $recipient = $this->counterpart($escrow, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            escrow: $escrow,
            recipient: $recipient,
            actor: $actor,
            type: 'escrow_released',
            event: 'released',
            title: 'Escrow released',
            message: "{$actor->name} released the simulated escrow for \"{$escrow->deal->title}\".",
        );
    }

    public function refunded(DealEscrow $escrow, User $actor): void
    {
        $recipient = $this->counterpart($escrow, $actor);

        if ($recipient === null) {
            return;
        }

        $this->create(
            escrow: $escrow,
            recipient: $recipient,
            actor: $actor,
            type: 'escrow_refunded',
            event: 'refunded',
            title: 'Escrow refunded',
            message: "{$actor->name} refunded the simulated escrow for \"{$escrow->deal->title}\".",
        );
    }

    private function counterpart(DealEscrow $escrow, User $actor): ?User
    {
        $counterpart = $escrow->counterpartFor($actor);

        if ($counterpart === null || $counterpart->is($actor)) {
            return null;
        }

        return $counterpart;
    }

    private function create(
        DealEscrow $escrow,
        User $recipient,
        User $actor,
        string $type,
        string $event,
        string $title,
        string $message,
    ): void {
        UserNotification::query()->firstOrCreate(
            [
                'user_id' => $recipient->id,
                'dedupe_key' => "escrow:{$escrow->public_id}:{$event}:{$recipient->id}",
            ],
            [
                'actor_id' => $actor->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'data' => [
                    'escrowId' => $escrow->public_id,
                    'dealId' => $escrow->deal->public_id,
                    'dealTitle' => $escrow->deal->title,
                    'amount' => Money::fromMinorUnits($escrow->amount_minor),
                    'amountMinor' => $escrow->amount_minor,
                    'currency' => $escrow->currency,
                    'status' => $escrow->status->value,
                    'simulated' => true,
                ],
            ],
        );
    }
}
