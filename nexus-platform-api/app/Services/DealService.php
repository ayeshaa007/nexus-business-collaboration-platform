<?php

namespace App\Services;

use App\Enums\DealActivityAction;
use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\EscrowStatus;
use App\Enums\UserRole;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class DealService
{
    public function __construct(
        private readonly DealActivityService $activity,
        private readonly DealNotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Deal
    {
        return DB::transaction(function () use ($actor, $data): Deal {
            /** @var User $counterpart */
            $counterpart = User::query()
                ->where('public_id', $data['counterpartId'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($counterpart->is($actor)) {
                throw ValidationException::withMessages([
                    'counterpartId' => 'You cannot create a deal with yourself.',
                ]);
            }

            if ($counterpart->isAdmin() || $actor->isAdmin()) {
                throw ValidationException::withMessages([
                    'counterpartId' => 'Administrator accounts cannot be deal parties.',
                ]);
            }

            [$entrepreneur, $investor] = $this->resolveParties($actor, $counterpart);

            $currency = DealCurrency::from($data['currency']);
            $minorUnits = Money::toMinorUnits($data['proposedAmount'], $currency->scale());

            /** @var Deal $deal */
            $deal = Deal::query()->create([
                'entrepreneur_id' => $entrepreneur->id,
                'investor_id' => $investor->id,
                'initiated_by_id' => $actor->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'proposed_amount_minor' => $minorUnits,
                'currency' => $currency,
                'status' => DealStatus::Proposed,
                'expected_close_date' => $data['expectedCloseDate'] ?? null,
                'last_activity_at' => now(),
            ]);

            $this->activity->log(
                $deal,
                $actor,
                DealActivityAction::Created,
                [],
                [
                    'title' => $deal->title,
                    'status' => $deal->status->value,
                    'proposedAmount' => Money::fromMinorUnits($minorUnits, $currency->scale()),
                    'currency' => $currency->value,
                    'expectedCloseDate' => $deal->expected_close_date?->toDateString(),
                    'entrepreneurId' => $entrepreneur->public_id,
                    'investorId' => $investor->public_id,
                ],
                ['initiatedBy' => $actor->public_id],
            );

            $this->notifications->proposed($deal, $actor);

            return $deal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Deal $deal, User $actor, array $data): Deal
    {
        return DB::transaction(function () use ($deal, $actor, $data): Deal {
            /** @var Deal $locked */
            $locked = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'title' => 'A rejected or closed deal can no longer be edited.',
                ]);
            }

            if ($locked->financialTermsLocked()) {
                $this->assertFinancialTermsUnchanged($locked, $data);
            }

            $oldValues = [];
            $newValues = [];
            $updates = [];

            if (array_key_exists('title', $data) && $data['title'] !== $locked->title) {
                $oldValues['title'] = $locked->title;
                $newValues['title'] = $data['title'];
                $updates['title'] = $data['title'];
            }

            if (array_key_exists('description', $data) && $data['description'] !== $locked->description) {
                $oldValues['description'] = $locked->description;
                $newValues['description'] = $data['description'];
                $updates['description'] = $data['description'];
            }

            $currency = $locked->currency;
            $minorUnits = $locked->proposed_amount_minor;
            $currencyChanged = array_key_exists('currency', $data)
                && $data['currency'] !== $locked->currency->value;

            if (array_key_exists('currency', $data)) {
                $currency = DealCurrency::from($data['currency']);
            }

            if (array_key_exists('proposedAmount', $data)) {
                $minorUnits = Money::toMinorUnits($data['proposedAmount'], $currency->scale());
            }

            if ($minorUnits !== $locked->proposed_amount_minor) {
                $oldValues['proposedAmount'] = Money::fromMinorUnits(
                    $locked->proposed_amount_minor,
                    $locked->currency->scale(),
                );
                $newValues['proposedAmount'] = Money::fromMinorUnits($minorUnits, $currency->scale());
                $updates['proposed_amount_minor'] = $minorUnits;
            }

            if ($currencyChanged) {
                $oldValues['currency'] = $locked->currency->value;
                $newValues['currency'] = $currency->value;
                $updates['currency'] = $currency;
            }

            $expectedCloseDate = $locked->expected_close_date?->toDateString();

            if (array_key_exists('expectedCloseDate', $data)) {
                $incoming = $data['expectedCloseDate'];
                $incomingDate = $incoming === null ? null : (string) $incoming;

                if ($incomingDate !== $expectedCloseDate) {
                    $oldValues['expectedCloseDate'] = $expectedCloseDate;
                    $newValues['expectedCloseDate'] = $incomingDate;
                    $updates['expected_close_date'] = $incomingDate;
                }
            }

            if ($updates === []) {
                return $locked;
            }

            $locked->fill($updates)->save();

            $this->activity->log(
                $locked,
                $actor,
                DealActivityAction::DetailsUpdated,
                $oldValues,
                $newValues,
                ['changedFields' => array_keys($newValues)],
            );

            return $locked;
        });
    }

    public function transition(Deal $deal, User $actor, DealStatus $target): Deal
    {
        return DB::transaction(function () use ($deal, $actor, $target): Deal {
            /** @var Deal $locked */
            $locked = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if (! $current->allows($target)) {
                throw ValidationException::withMessages([
                    'status' => "A deal cannot move from {$current->label()} to {$target->label()}.",
                ]);
            }

            if ($target->isTerminal()) {
                $this->assertNoActiveEscrowBlocksTerminalTransition($locked, $target);
            }

            $updates = ['status' => $target];

            if ($target === DealStatus::Accepted) {
                $updates['accepted_at'] = now();
            } elseif ($target === DealStatus::Rejected) {
                $updates['rejected_at'] = now();
            } elseif ($target === DealStatus::Closed) {
                $updates['closed_at'] = now();
            }

            $locked->fill($updates)->save();

            $action = match ($target) {
                DealStatus::Accepted => DealActivityAction::Accepted,
                DealStatus::Rejected => DealActivityAction::Rejected,
                DealStatus::Closed => DealActivityAction::Closed,
                default => DealActivityAction::StatusChanged,
            };

            $this->activity->log(
                $locked,
                $actor,
                $action,
                ['status' => $current->value],
                ['status' => $target->value],
            );

            $this->notifications->statusChanged($locked, $actor, $current, $target);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertFinancialTermsUnchanged(Deal $deal, array $data): void
    {
        $errors = [];

        if (array_key_exists('currency', $data) && $data['currency'] !== $deal->currency->value) {
            $errors['currency'] = 'The deal currency cannot be changed once the deal has been accepted or has an escrow.';
        }

        if (array_key_exists('proposedAmount', $data)) {
            $incomingMinor = null;

            try {
                $incomingMinor = Money::toMinorUnits(
                    (string) $data['proposedAmount'],
                    $deal->currency->scale(),
                );
            } catch (InvalidArgumentException) {
                $errors['proposedAmount'] = 'The proposed amount is not a valid money value.';
            }

            if ($incomingMinor !== null && $incomingMinor !== $deal->proposed_amount_minor) {
                $errors['proposedAmount'] = 'The proposed amount cannot be changed once the deal has been accepted or has an escrow.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertNoActiveEscrowBlocksTerminalTransition(Deal $deal, DealStatus $target): void
    {
        /** @var DealEscrow|null $escrow */
        $escrow = DealEscrow::query()
            ->where('deal_id', $deal->id)
            ->lockForUpdate()
            ->first();

        if ($escrow === null || $escrow->status->isTerminal()) {
            return;
        }

        $message = match ($escrow->status) {
            EscrowStatus::Pending => "The deal cannot be moved to {$target->label()} while its escrow is pending funding. Cancel the escrow or complete its funding and settlement first.",
            EscrowStatus::Funded => "The deal cannot be moved to {$target->label()} while its escrow is funded. Release or refund the escrow first.",
            EscrowStatus::ReleaseRequested => "The deal cannot be moved to {$target->label()} while its escrow has a pending release request. Approve the release or refund the escrow first.",
            default => "The deal cannot be moved to {$target->label()} while it has an active escrow.",
        };

        throw ValidationException::withMessages(['status' => $message]);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function resolveParties(User $actor, User $counterpart): array
    {
        if ($actor->role === UserRole::Entrepreneur && $counterpart->role === UserRole::Investor) {
            return [$actor, $counterpart];
        }

        if ($actor->role === UserRole::Investor && $counterpart->role === UserRole::Entrepreneur) {
            return [$counterpart, $actor];
        }

        throw ValidationException::withMessages([
            'counterpartId' => 'The counterpart must have the opposite entrepreneur or investor role.',
        ]);
    }
}
