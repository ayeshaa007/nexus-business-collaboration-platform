<?php

namespace App\Services;

use App\Enums\LedgerAccountType;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use LogicException;

class LedgerService
{
    /**
     * Append a balanced double-entry transaction to the ledger.
     *
     * Every financial movement produces exactly one wallet leg and one
     * counter leg (system account or escrow account) with equal amounts.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Wallet $wallet,
        WalletTransactionType $type,
        int $amountMinor,
        string $description,
        LedgerAccountType $counterAccountType,
        string $counterAccountKey,
        ?string $idempotencyKey = null,
        ?Deal $deal = null,
        ?DealEscrow $escrow = null,
        array $metadata = [],
    ): WalletTransaction {
        if ($amountMinor <= 0) {
            throw new LogicException('A ledger transaction amount must be greater than zero.');
        }

        /** @var WalletTransaction $transaction */
        $transaction = $wallet->transactions()->create([
            'deal_id' => $deal?->id,
            'deal_escrow_id' => $escrow?->id,
            'type' => $type,
            'status' => WalletTransactionStatus::Completed,
            'amount_minor' => $amountMinor,
            'currency' => $wallet->currency->value,
            'description' => $description,
            'idempotency_key' => $idempotencyKey,
            'balance_after_minor' => $wallet->balance_minor,
            'reserved_after_minor' => $wallet->reserved_minor,
            'metadata' => $metadata === [] ? null : array_merge(['simulated' => true], $metadata),
        ]);

        $walletDirection = $type->walletDirection();

        $entries = [
            [
                'account_type' => LedgerAccountType::Wallet,
                'account_key' => 'wallet:'.$wallet->id,
                'direction' => $walletDirection,
                'amount_minor' => $amountMinor,
                'currency' => $wallet->currency->value,
            ],
            [
                'account_type' => $counterAccountType,
                'account_key' => $counterAccountKey,
                'direction' => $walletDirection->opposite(),
                'amount_minor' => $amountMinor,
                'currency' => $wallet->currency->value,
            ],
        ];

        $transaction->ledgerEntries()->createMany($entries);

        $this->assertBalanced($transaction);

        return $transaction;
    }

    public function assertBalanced(WalletTransaction $transaction): void
    {
        $entries = $transaction->ledgerEntries()->get();

        $debits = $entries
            ->filter(fn (LedgerEntry $entry): bool => $entry->direction->value === 'debit')
            ->sum('amount_minor');
        $credits = $entries
            ->filter(fn (LedgerEntry $entry): bool => $entry->direction->value === 'credit')
            ->sum('amount_minor');

        if ($debits !== $credits) {
            throw new LogicException('Unbalanced ledger transaction detected.');
        }

        if ($entries->isEmpty()) {
            throw new LogicException('A ledger transaction must contain entries.');
        }
    }
}
