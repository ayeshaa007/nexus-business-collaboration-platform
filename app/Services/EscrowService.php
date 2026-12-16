<?php

namespace App\Services;

use App\Enums\DealStatus;
use App\Enums\EscrowActivityAction;
use App\Enums\EscrowStatus;
use App\Enums\LedgerAccountType;
use App\Enums\WalletTransactionType;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\DealEscrowConstraintViolation;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class EscrowService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly EscrowActivityService $activity,
        private readonly EscrowNotificationService $notifications,
        private readonly WalletService $wallets,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, Deal $deal, array $data): DealEscrow
    {
        return DB::transaction(function () use ($actor, $deal, $data): DealEscrow {
            /** @var Deal $lockedDeal */
            $lockedDeal = Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();

            $this->assertParticipantDeal($lockedDeal, $actor);

            if ($lockedDeal->status !== DealStatus::Accepted) {
                throw ValidationException::withMessages([
                    'deal' => 'Only accepted deals can create a simulated escrow.',
                ]);
            }

            if (DealEscrow::query()->where('deal_id', $lockedDeal->id)->exists()) {
                throw ValidationException::withMessages([
                    'deal' => 'This deal already has an escrow record.',
                ]);
            }

            $currency = $lockedDeal->currency;
            $requestedCurrency = $data['currency'] ?? null;

            if (is_string($requestedCurrency) && $requestedCurrency !== $currency->value) {
                throw ValidationException::withMessages([
                    'currency' => 'The escrow currency must match the deal currency.',
                ]);
            }

            $amountMinor = $lockedDeal->proposed_amount_minor;

            if (($data['amount'] ?? null) !== null) {
                try {
                    $amountMinor = Money::toMinorUnits((string) $data['amount'], $currency->scale());
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'amount' => 'The escrow amount is not a valid money value.',
                    ]);
                }
            }

            if ($amountMinor <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'The escrow amount must be greater than zero.',
                ]);
            }

            if ($amountMinor > $lockedDeal->proposed_amount_minor) {
                throw ValidationException::withMessages([
                    'amount' => 'The escrow amount cannot exceed the accepted deal amount.',
                ]);
            }

            /** @var DealEscrow $escrow */
            try {
                $escrow = DealEscrow::query()->create([
                    'deal_id' => $lockedDeal->id,
                    'initiated_by_id' => $actor->id,
                    'funder_id' => $lockedDeal->investor_id,
                    'beneficiary_id' => $lockedDeal->entrepreneur_id,
                    'amount_minor' => $amountMinor,
                    'currency' => $currency->value,
                    'status' => EscrowStatus::Pending,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                if (! DealEscrowConstraintViolation::isDuplicateDeal($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'deal' => 'This deal already has an escrow record.',
                ]);
            }

            $this->activity->log(
                $escrow,
                $actor,
                EscrowActivityAction::Created,
                [],
                [
                    'status' => EscrowStatus::Pending->value,
                    'amount' => Money::fromMinorUnits($amountMinor, $currency->scale()),
                    'currency' => $currency->value,
                ],
                ['dealId' => $lockedDeal->public_id],
            );

            return $this->load($escrow);
        });
    }

    public function fund(DealEscrow $escrow, User $actor, string $idempotencyKey): DealEscrow
    {
        return DB::transaction(function () use ($escrow, $actor, $idempotencyKey): DealEscrow {
            /** @var DealEscrow $locked */
            $locked = DealEscrow::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['deal', 'funder', 'beneficiary']);
            $this->assertParticipant($locked, $actor);

            $wallet = $this->wallets->lockWalletForUser($locked->funder_id, $locked->currency);

            if (! $locked->isFunder($actor)) {
                throw new AuthorizationException('Only the investor funding this escrow can fund it.');
            }

            $existing = $wallet === null ? null : $this->existingTransaction(
                $wallet,
                $locked,
                $idempotencyKey,
                WalletTransactionType::EscrowReserve,
                $locked->amount_minor,
            );

            if ($existing !== null) {
                return $this->load($locked);
            }

            if ($locked->status !== EscrowStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Only a pending escrow can be funded.',
                ]);
            }

            $this->assertEscrowMatchesAcceptedDealForFunding($locked);

            if ($wallet === null) {
                throw ValidationException::withMessages([
                    'wallet' => "You need a {$locked->currency} wallet with simulated funds to fund this escrow.",
                ]);
            }

            if ($wallet->balance_minor < $locked->amount_minor) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient available simulated funds to fund this escrow.',
                ]);
            }

            $wallet->balance_minor -= $locked->amount_minor;
            $wallet->reserved_minor += $locked->amount_minor;
            $wallet->save();

            $transaction = $this->ledger->record(
                wallet: $wallet,
                type: WalletTransactionType::EscrowReserve,
                amountMinor: $locked->amount_minor,
                description: 'Escrow reservation for '.$locked->deal->title,
                counterAccountType: LedgerAccountType::Escrow,
                counterAccountKey: 'escrow:'.$locked->id,
                idempotencyKey: $idempotencyKey,
                deal: $locked->deal,
                escrow: $locked,
                metadata: ['funderId' => $locked->funder->public_id],
            );

            $locked->status = EscrowStatus::Funded;
            $locked->funded_at = now();
            $locked->save();

            $this->activity->log(
                $locked,
                $actor,
                EscrowActivityAction::Funded,
                ['status' => EscrowStatus::Pending->value],
                ['status' => EscrowStatus::Funded->value],
                ['walletTransactionId' => $transaction->public_id],
            );

            $this->notifications->funded($locked, $actor);

            return $this->load($locked);
        });
    }

    public function requestRelease(DealEscrow $escrow, User $actor): DealEscrow
    {
        return DB::transaction(function () use ($escrow, $actor): DealEscrow {
            /** @var DealEscrow $locked */
            $locked = DealEscrow::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['deal', 'funder', 'beneficiary']);
            $this->assertParticipant($locked, $actor);

            if (! $locked->isBeneficiary($actor)) {
                throw new AuthorizationException('Only the entrepreneur receiving the funds can request a release.');
            }

            if ($locked->status !== EscrowStatus::Funded) {
                throw ValidationException::withMessages([
                    'status' => 'Only a funded escrow can have its release requested.',
                ]);
            }

            $locked->status = EscrowStatus::ReleaseRequested;
            $locked->release_requested_at = now();
            $locked->save();

            $this->activity->log(
                $locked,
                $actor,
                EscrowActivityAction::ReleaseRequested,
                ['status' => EscrowStatus::Funded->value],
                ['status' => EscrowStatus::ReleaseRequested->value],
            );

            $this->notifications->releaseRequested($locked, $actor);

            return $this->load($locked);
        });
    }

    public function release(DealEscrow $escrow, User $actor, string $idempotencyKey): DealEscrow
    {
        return DB::transaction(function () use ($escrow, $actor, $idempotencyKey): DealEscrow {
            /** @var DealEscrow $locked */
            $locked = DealEscrow::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['deal', 'funder', 'beneficiary']);
            $this->assertParticipant($locked, $actor);

            $beneficiaryWallet = $this->wallets->lockWalletForUser($locked->beneficiary_id, $locked->currency);

            if (! $locked->isFunder($actor)) {
                throw new AuthorizationException('Only the funding investor can approve the release.');
            }

            $existing = $beneficiaryWallet === null ? null : $this->existingTransaction(
                $beneficiaryWallet,
                $locked,
                $idempotencyKey,
                WalletTransactionType::EscrowRelease,
                $locked->amount_minor,
            );

            if ($existing !== null) {
                return $this->load($locked);
            }

            if ($locked->status !== EscrowStatus::ReleaseRequested) {
                throw ValidationException::withMessages([
                    'status' => 'Only an escrow with a pending release request can be released.',
                ]);
            }

            $funderWallet = $this->wallets->lockWalletForUser($locked->funder_id, $locked->currency);

            if ($funderWallet === null || $funderWallet->reserved_minor < $locked->amount_minor) {
                throw ValidationException::withMessages([
                    'amount' => 'The reserved simulated funds for this escrow are no longer available.',
                ]);
            }

            if ($beneficiaryWallet === null) {
                $beneficiaryWallet = Wallet::query()->firstOrCreate(
                    ['user_id' => $locked->beneficiary_id, 'currency' => $locked->currency],
                    ['balance_minor' => 0, 'reserved_minor' => 0],
                );
                $beneficiaryWallet = $this->wallets->lockWallet($beneficiaryWallet);
            }

            $funderWallet->reserved_minor -= $locked->amount_minor;
            $funderWallet->save();

            $beneficiaryWallet->balance_minor += $locked->amount_minor;
            $beneficiaryWallet->save();

            $transaction = $this->ledger->record(
                wallet: $beneficiaryWallet,
                type: WalletTransactionType::EscrowRelease,
                amountMinor: $locked->amount_minor,
                description: 'Escrow release for '.$locked->deal->title,
                counterAccountType: LedgerAccountType::Escrow,
                counterAccountKey: 'escrow:'.$locked->id,
                idempotencyKey: $idempotencyKey,
                deal: $locked->deal,
                escrow: $locked,
                metadata: [
                    'funderId' => $locked->funder->public_id,
                    'beneficiaryId' => $locked->beneficiary->public_id,
                ],
            );

            $locked->status = EscrowStatus::Released;
            $locked->released_at = now();
            $locked->save();

            $this->activity->log(
                $locked,
                $actor,
                EscrowActivityAction::Released,
                ['status' => EscrowStatus::ReleaseRequested->value],
                ['status' => EscrowStatus::Released->value],
                ['walletTransactionId' => $transaction->public_id],
            );

            $this->notifications->released($locked, $actor);

            return $this->load($locked);
        });
    }

    public function refund(DealEscrow $escrow, User $actor, string $idempotencyKey): DealEscrow
    {
        return DB::transaction(function () use ($escrow, $actor, $idempotencyKey): DealEscrow {
            /** @var DealEscrow $locked */
            $locked = DealEscrow::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['deal', 'funder', 'beneficiary']);
            $this->assertParticipant($locked, $actor);

            $funderWallet = $this->wallets->lockWalletForUser($locked->funder_id, $locked->currency);

            if (! $locked->isFunder($actor)) {
                throw new AuthorizationException('Only the funding investor can refund this escrow.');
            }

            $existing = $funderWallet === null ? null : $this->existingTransaction(
                $funderWallet,
                $locked,
                $idempotencyKey,
                WalletTransactionType::EscrowRefund,
                $locked->amount_minor,
            );

            if ($existing !== null) {
                return $this->load($locked);
            }

            if (! in_array($locked->status, [EscrowStatus::Funded, EscrowStatus::ReleaseRequested], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only a funded or release-requested escrow can be refunded.',
                ]);
            }

            if ($funderWallet === null || $funderWallet->reserved_minor < $locked->amount_minor) {
                throw ValidationException::withMessages([
                    'amount' => 'The reserved simulated funds for this escrow are no longer available.',
                ]);
            }

            $previousStatus = $locked->status;

            $funderWallet->reserved_minor -= $locked->amount_minor;
            $funderWallet->balance_minor += $locked->amount_minor;
            $funderWallet->save();

            $transaction = $this->ledger->record(
                wallet: $funderWallet,
                type: WalletTransactionType::EscrowRefund,
                amountMinor: $locked->amount_minor,
                description: 'Escrow refund for '.$locked->deal->title,
                counterAccountType: LedgerAccountType::Escrow,
                counterAccountKey: 'escrow:'.$locked->id,
                idempotencyKey: $idempotencyKey,
                deal: $locked->deal,
                escrow: $locked,
                metadata: ['funderId' => $locked->funder->public_id],
            );

            $locked->status = EscrowStatus::Refunded;
            $locked->refunded_at = now();
            $locked->save();

            $this->activity->log(
                $locked,
                $actor,
                EscrowActivityAction::Refunded,
                ['status' => $previousStatus->value],
                ['status' => EscrowStatus::Refunded->value],
                ['walletTransactionId' => $transaction->public_id],
            );

            $this->notifications->refunded($locked, $actor);

            return $this->load($locked);
        });
    }

    public function cancel(DealEscrow $escrow, User $actor, ?string $reason = null): DealEscrow
    {
        return DB::transaction(function () use ($escrow, $actor, $reason): DealEscrow {
            /** @var DealEscrow $locked */
            $locked = DealEscrow::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['deal', 'funder', 'beneficiary']);
            $this->assertParticipant($locked, $actor);

            if ($locked->status !== EscrowStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unfunded escrow can be cancelled.',
                ]);
            }

            $locked->status = EscrowStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->cancellation_reason = $reason;
            $locked->save();

            $this->activity->log(
                $locked,
                $actor,
                EscrowActivityAction::Cancelled,
                ['status' => EscrowStatus::Pending->value],
                ['status' => EscrowStatus::Cancelled->value],
                $reason === null ? [] : ['reason' => $reason],
            );

            return $this->load($locked);
        });
    }

    public function load(DealEscrow $escrow): DealEscrow
    {
        return $escrow->fresh([
            'deal.entrepreneur',
            'deal.investor',
            'initiatedBy',
            'funder',
            'beneficiary',
            'activities.actor',
        ]);
    }

    private function assertParticipantDeal(Deal $deal, User $actor): void
    {
        if ($actor->isAdmin() || ! $deal->isParticipant($actor)) {
            throw new AuthorizationException('Only deal participants can access this escrow.');
        }
    }

    private function assertParticipant(DealEscrow $escrow, User $actor): void
    {
        if ($actor->isAdmin() || ! $escrow->isParticipant($actor)) {
            throw new AuthorizationException('Only escrow participants can access this escrow.');
        }
    }

    /**
     * The escrow snapshot stays immutable, so funding only proceeds when it is
     * still compatible with the authoritative accepted deal terms. Partial
     * escrows remain valid as long as they do not exceed the deal amount.
     */
    private function assertEscrowMatchesAcceptedDealForFunding(DealEscrow $escrow): void
    {
        $deal = $escrow->deal;

        if ($deal === null || $deal->status !== DealStatus::Accepted) {
            throw ValidationException::withMessages([
                'deal' => 'Only an escrow for an accepted deal can be funded.',
            ]);
        }

        if ($escrow->currency !== $deal->currency->value) {
            throw ValidationException::withMessages([
                'currency' => 'The escrow currency no longer matches the accepted deal currency.',
            ]);
        }

        if ($escrow->amount_minor <= 0 || $escrow->amount_minor > $deal->proposed_amount_minor) {
            throw ValidationException::withMessages([
                'amount' => 'The escrow amount is not compatible with the accepted deal amount.',
            ]);
        }
    }

    /**
     * Idempotency keys are unique per wallet in the database. A stored key is
     * only replayed when the complete operation identity matches: wallet,
     * operation type, amount, and target escrow. Any other reuse is a conflict
     * and must not be treated as a successful retry.
     */
    private function existingTransaction(
        Wallet $wallet,
        DealEscrow $escrow,
        string $idempotencyKey,
        WalletTransactionType $type,
        int $amountMinor,
    ): ?WalletTransaction {
        if (trim($idempotencyKey) === '') {
            throw ValidationException::withMessages([
                'idempotencyKey' => 'An idempotency key is required for financial operations.',
            ]);
        }

        /** @var WalletTransaction|null $existing */
        $existing = WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();

        if ($existing === null) {
            return null;
        }

        if (
            $existing->type === $type
            && $existing->amount_minor === $amountMinor
            && (int) $existing->deal_escrow_id === (int) $escrow->id
        ) {
            return $existing;
        }

        throw new HttpException(409, 'This idempotency key was already used for a different financial operation or escrow.');
    }
}
