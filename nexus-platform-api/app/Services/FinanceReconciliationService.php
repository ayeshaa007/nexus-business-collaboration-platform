<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only consistency audit for the simulated financial subsystem.
 *
 * Queries the tables directly so drift caused by direct database access or a
 * failed partial write is detected instead of being hidden by model casts.
 */
class FinanceReconciliationService
{
    /**
     * @var array<int, string>
     */
    private const WALLET_CURRENCIES = ['USD', 'EUR', 'GBP'];

    /**
     * @var array<int, string>
     */
    private const TRANSACTION_TYPES = [
        'deposit',
        'withdrawal',
        'escrow_reserve',
        'escrow_release',
        'escrow_refund',
    ];

    /**
     * @var array<int, string>
     */
    private const TRANSACTION_STATUSES = ['completed', 'pending', 'failed'];

    /**
     * @var array<int, string>
     */
    private const ESCROW_TRANSACTION_TYPES = [
        'escrow_reserve',
        'escrow_release',
        'escrow_refund',
    ];

    /**
     * @var array<int, string>
     */
    private const ESCROW_STATUSES = [
        'pending',
        'funded',
        'release_requested',
        'released',
        'refunded',
        'cancelled',
    ];

    /**
     * @var array<int, string>
     */
    private const LEDGER_ACCOUNT_TYPES = ['wallet', 'escrow', 'system'];

    /**
     * @var array<int, string>
     */
    private const LEDGER_DIRECTIONS = ['debit', 'credit'];

    /**
     * @return list<string>
     */
    public function issues(): array
    {
        $issues = [];
        $add = static function (string $category, string $message) use (&$issues): void {
            $issues[] = "[{$category}] {$message}";
        };

        $wallets = DB::table('wallets')->orderBy('id')->get()->keyBy(fn ($wallet) => (int) $wallet->id);
        $transactions = DB::table('wallet_transactions')->orderBy('id')->get();
        $entries = DB::table('ledger_entries')->orderBy('id')->get();
        $escrows = DB::table('deal_escrows')->orderBy('id')->get()->keyBy(fn ($escrow) => (int) $escrow->id);
        $deals = DB::table('deals')->orderBy('id')->get()->keyBy(fn ($deal) => (int) $deal->id);
        $userIds = DB::table('users')->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true]);

        $transactionsById = $transactions->keyBy(fn ($transaction) => (int) $transaction->id);
        $transactionsByWallet = $transactions->groupBy(fn ($transaction) => (int) $transaction->wallet_id);
        $entriesByTransaction = $entries->groupBy(fn ($entry) => (int) $entry->wallet_transaction_id);

        $this->checkWallets(
            $wallets,
            $transactionsByWallet,
            $entries,
            $escrows,
            $userIds,
            $add,
        );

        $this->checkTransactions(
            $transactions,
            $wallets,
            $escrows,
            $deals,
            $entriesByTransaction,
            $add,
        );

        $this->checkEntries($entries, $transactionsById, $add);
        $this->checkEscrows($escrows, $deals, $wallets, $userIds, $transactions, $add);

        return $issues;
    }

    /**
     * @param  Collection<int, object>  $wallets
     * @param  Collection<int, Collection<int, object>>  $transactionsByWallet
     * @param  Collection<int, object>  $entries
     * @param  Collection<int, object>  $escrows
     * @param  Collection<int, bool>  $userIds
     * @param  callable(string, string): void  $add
     */
    private function checkWallets(
        Collection $wallets,
        Collection $transactionsByWallet,
        Collection $entries,
        Collection $escrows,
        Collection $userIds,
        callable $add,
    ): void {
        $expectedReserved = [];

        foreach ($escrows as $escrow) {
            if (! in_array($escrow->status, ['funded', 'release_requested'], true)) {
                continue;
            }

            $key = ((int) $escrow->funder_id).'|'.$escrow->currency;
            $expectedReserved[$key] = ($expectedReserved[$key] ?? 0) + (int) $escrow->amount_minor;
        }

        $ledgerWalletBalances = [];

        foreach ($entries as $entry) {
            if (! preg_match('/^wallet:(\d+)$/', (string) $entry->account_key, $matches)) {
                continue;
            }

            $walletId = (int) $matches[1];
            $delta = match ($entry->direction) {
                'credit' => (int) $entry->amount_minor,
                'debit' => -(int) $entry->amount_minor,
                default => 0,
            };

            $ledgerWalletBalances[$walletId] = ($ledgerWalletBalances[$walletId] ?? 0) + $delta;
        }

        foreach ($wallets as $wallet) {
            $walletId = (int) $wallet->id;
            $userId = (int) $wallet->user_id;

            if (! $userIds->has($userId)) {
                $add('wallet', "Wallet {$wallet->public_id} references missing user {$wallet->user_id}.");
            }

            if (! in_array($wallet->currency, self::WALLET_CURRENCIES, true)) {
                $add('wallet', "Wallet {$wallet->public_id} has unsupported currency {$wallet->currency}.");
            }

            if ((int) $wallet->balance_minor < 0 || (int) $wallet->reserved_minor < 0) {
                $add('wallet', "Wallet {$wallet->public_id} has a negative balance or reserved amount.");
            }

            $runningBalance = 0;
            /** @var Collection<int, object> $walletTransactions */
            $walletTransactions = $transactionsByWallet->get($walletId, collect());

            foreach ($walletTransactions as $transaction) {
                if (! in_array($transaction->type, self::TRANSACTION_TYPES, true)) {
                    continue;
                }

                $amount = (int) $transaction->amount_minor;
                $runningBalance += match ($transaction->type) {
                    'deposit', 'escrow_release', 'escrow_refund' => $amount,
                    'withdrawal', 'escrow_reserve' => -$amount,
                };

                if ((int) $transaction->balance_after_minor !== $runningBalance) {
                    $add(
                        'transaction',
                        "Transaction {$transaction->public_id} has balance_after_minor "
                        ."{$transaction->balance_after_minor}; expected {$runningBalance}.",
                    );
                }
            }

            if ($runningBalance !== (int) $wallet->balance_minor) {
                $add(
                    'wallet',
                    "Wallet {$wallet->public_id} balance_minor is {$wallet->balance_minor}; "
                    ."transactions replay to {$runningBalance}.",
                );
            }

            $ledgerBalance = $ledgerWalletBalances[$walletId] ?? 0;

            if ($ledgerBalance !== (int) $wallet->balance_minor) {
                $add(
                    'wallet',
                    "Wallet {$wallet->public_id} balance_minor is {$wallet->balance_minor}; "
                    ."ledger wallet account nets to {$ledgerBalance}.",
                );
            }

            $expectedReservedMinor = $expectedReserved[$userId.'|'.$wallet->currency] ?? 0;

            if ($expectedReservedMinor !== (int) $wallet->reserved_minor) {
                $add(
                    'wallet',
                    "Wallet {$wallet->public_id} reserved_minor is {$wallet->reserved_minor}; "
                    ."active escrows require {$expectedReservedMinor}.",
                );
            }
        }

        foreach ($ledgerWalletBalances as $walletId => $balance) {
            if (! $wallets->has($walletId)) {
                $add('ledger', "Ledger entries reference missing wallet account wallet:{$walletId}.");
            }
        }
    }

    /**
     * @param  Collection<int, object>  $transactions
     * @param  Collection<int, object>  $wallets
     * @param  Collection<int, object>  $escrows
     * @param  Collection<int, object>  $deals
     * @param  Collection<int, Collection<int, object>>  $entriesByTransaction
     * @param  callable(string, string): void  $add
     */
    private function checkTransactions(
        Collection $transactions,
        Collection $wallets,
        Collection $escrows,
        Collection $deals,
        Collection $entriesByTransaction,
        callable $add,
    ): void {
        foreach ($transactions as $transaction) {
            $transactionId = (int) $transaction->id;
            $wallet = $wallets->get((int) $transaction->wallet_id);
            $amount = (int) $transaction->amount_minor;
            $typeValid = in_array($transaction->type, self::TRANSACTION_TYPES, true);

            if ($wallet === null) {
                $add('transaction', "Transaction {$transaction->public_id} references missing wallet {$transaction->wallet_id}.");
            }

            if (! $typeValid) {
                $add('transaction', "Transaction {$transaction->public_id} has unknown type {$transaction->type}.");
            }

            if (! in_array($transaction->status, self::TRANSACTION_STATUSES, true)) {
                $add('transaction', "Transaction {$transaction->public_id} has unknown status {$transaction->status}.");
            }

            if ($amount <= 0) {
                $add('transaction', "Transaction {$transaction->public_id} has non-positive amount {$transaction->amount_minor}.");
            }

            if ($wallet !== null && $transaction->currency !== $wallet->currency) {
                $add(
                    'transaction',
                    "Transaction {$transaction->public_id} currency {$transaction->currency} "
                    ."does not match wallet {$wallet->public_id} currency {$wallet->currency}.",
                );
            }

            $isEscrowTransaction = in_array($transaction->type, self::ESCROW_TRANSACTION_TYPES, true);

            if ($isEscrowTransaction) {
                if ($transaction->deal_id === null || $transaction->deal_escrow_id === null) {
                    $add(
                        'transaction',
                        "Escrow transaction {$transaction->public_id} is missing its deal or escrow reference.",
                    );
                }

                if ($transaction->deal_id !== null && ! $deals->has((int) $transaction->deal_id)) {
                    $add('transaction', "Transaction {$transaction->public_id} references missing deal {$transaction->deal_id}.");
                }

                $escrow = $transaction->deal_escrow_id === null
                    ? null
                    : $escrows->get((int) $transaction->deal_escrow_id);

                if ($transaction->deal_escrow_id !== null && $escrow === null) {
                    $add(
                        'transaction',
                        "Transaction {$transaction->public_id} references missing escrow {$transaction->deal_escrow_id}.",
                    );
                }

                if ($escrow !== null) {
                    if ($transaction->deal_id !== null && (int) $transaction->deal_id !== (int) $escrow->deal_id) {
                        $add(
                            'transaction',
                            "Transaction {$transaction->public_id} deal {$transaction->deal_id} "
                            ."does not match escrow {$escrow->public_id} deal {$escrow->deal_id}.",
                        );
                    }

                    if ($transaction->currency !== $escrow->currency) {
                        $add(
                            'transaction',
                            "Transaction {$transaction->public_id} currency {$transaction->currency} "
                            ."does not match escrow {$escrow->public_id} currency {$escrow->currency}.",
                        );
                    }

                    if ($wallet !== null) {
                        $expectedUserId = $transaction->type === 'escrow_release'
                            ? (int) $escrow->beneficiary_id
                            : (int) $escrow->funder_id;

                        if ((int) $wallet->user_id !== $expectedUserId) {
                            $add(
                                'transaction',
                                "Transaction {$transaction->public_id} is recorded on wallet {$wallet->public_id} "
                                .'for the wrong escrow participant.',
                            );
                        }
                    }
                }
            } elseif (in_array($transaction->type, ['deposit', 'withdrawal'], true)
                && ($transaction->deal_id !== null || $transaction->deal_escrow_id !== null)) {
                $add(
                    'transaction',
                    "Non-escrow transaction {$transaction->public_id} unexpectedly references a deal or escrow.",
                );
            }

            /** @var Collection<int, object> $transactionEntries */
            $transactionEntries = $entriesByTransaction->get($transactionId, collect());

            $this->checkTransactionLedger($transaction, $transactionEntries, $amount, $add);
        }
    }

    /**
     * @param  Collection<int, object>  $transactionEntries
     * @param  callable(string, string): void  $add
     */
    private function checkTransactionLedger(
        object $transaction,
        Collection $transactionEntries,
        int $amount,
        callable $add,
    ): void {
        if ($transactionEntries->isEmpty()) {
            $add('ledger', "Transaction {$transaction->public_id} has no ledger entries.");

            return;
        }

        $debits = $transactionEntries
            ->where('direction', 'debit')
            ->sum(fn ($entry) => (int) $entry->amount_minor);
        $credits = $transactionEntries
            ->where('direction', 'credit')
            ->sum(fn ($entry) => (int) $entry->amount_minor);

        if ($debits !== $credits) {
            $add(
                'ledger',
                "Transaction {$transaction->public_id} ledger entries are unbalanced: "
                ."debits={$debits}, credits={$credits}.",
            );
        }

        if ($debits !== $amount || $credits !== $amount) {
            $add(
                'ledger',
                "Transaction {$transaction->public_id} ledger total does not match transaction amount {$amount}: "
                ."debits={$debits}, credits={$credits}.",
            );
        }

        if ($transactionEntries->count() !== 2) {
            $add(
                'ledger',
                "Transaction {$transaction->public_id} has {$transactionEntries->count()} ledger entries; expected 2.",
            );
        }

        $walletKey = 'wallet:'.$transaction->wallet_id;
        $walletLeg = $transactionEntries->first(
            fn ($entry) => $entry->account_type === 'wallet' && $entry->account_key === $walletKey,
        );
        $counterLeg = $transactionEntries->first(
            fn ($entry) => ! ($entry->account_type === 'wallet' && $entry->account_key === $walletKey),
        );

        $expectedWalletDirection = match ($transaction->type) {
            'deposit', 'escrow_release', 'escrow_refund' => 'credit',
            'withdrawal', 'escrow_reserve' => 'debit',
            default => null,
        };

        $expectedCounterAccountType = match ($transaction->type) {
            'deposit', 'withdrawal' => 'system',
            'escrow_reserve', 'escrow_release', 'escrow_refund' => 'escrow',
            default => null,
        };

        $expectedCounterKey = match ($transaction->type) {
            'deposit' => 'system:deposits',
            'withdrawal' => 'system:withdrawals',
            'escrow_reserve', 'escrow_release', 'escrow_refund' => $transaction->deal_escrow_id === null
                ? null
                : 'escrow:'.$transaction->deal_escrow_id,
            default => null,
        };

        if ($walletLeg === null) {
            $add('ledger', "Transaction {$transaction->public_id} is missing its wallet ledger leg {$walletKey}.");
        } else {
            if ($expectedWalletDirection !== null && $walletLeg->direction !== $expectedWalletDirection) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} wallet leg direction {$walletLeg->direction} "
                    ."does not match expected {$expectedWalletDirection}.",
                );
            }

            if ((int) $walletLeg->amount_minor !== $amount) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} wallet leg amount {$walletLeg->amount_minor} "
                    ."does not match transaction amount {$amount}.",
                );
            }

            if ($walletLeg->currency !== $transaction->currency) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} wallet leg currency {$walletLeg->currency} "
                    ."does not match transaction currency {$transaction->currency}.",
                );
            }
        }

        if ($counterLeg === null) {
            $add('ledger', "Transaction {$transaction->public_id} is missing its counter ledger leg.");
        } else {
            if ($expectedCounterAccountType !== null && $counterLeg->account_type !== $expectedCounterAccountType) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} counter leg account_type {$counterLeg->account_type} "
                    ."does not match expected {$expectedCounterAccountType}.",
                );
            }

            if ($expectedCounterKey !== null && $counterLeg->account_key !== $expectedCounterKey) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} counter leg account_key {$counterLeg->account_key} "
                    ."does not match expected {$expectedCounterKey}.",
                );
            }

            if ($expectedWalletDirection !== null) {
                $expectedCounterDirection = $expectedWalletDirection === 'credit' ? 'debit' : 'credit';

                if ($counterLeg->direction !== $expectedCounterDirection) {
                    $add(
                        'ledger',
                        "Transaction {$transaction->public_id} counter leg direction {$counterLeg->direction} "
                        ."does not match expected {$expectedCounterDirection}.",
                    );
                }
            }

            if ((int) $counterLeg->amount_minor !== $amount) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} counter leg amount {$counterLeg->amount_minor} "
                    ."does not match transaction amount {$amount}.",
                );
            }

            if ($counterLeg->currency !== $transaction->currency) {
                $add(
                    'ledger',
                    "Transaction {$transaction->public_id} counter leg currency {$counterLeg->currency} "
                    ."does not match transaction currency {$transaction->currency}.",
                );
            }
        }
    }

    /**
     * @param  Collection<int, object>  $entries
     * @param  Collection<int, object>  $transactionsById
     * @param  callable(string, string): void  $add
     */
    private function checkEntries(Collection $entries, Collection $transactionsById, callable $add): void
    {
        $totalDebits = 0;
        $totalCredits = 0;

        foreach ($entries as $entry) {
            if (! $transactionsById->has((int) $entry->wallet_transaction_id)) {
                $add(
                    'ledger',
                    "Ledger entry {$entry->public_id} references missing transaction {$entry->wallet_transaction_id}.",
                );
            }

            if (! in_array($entry->account_type, self::LEDGER_ACCOUNT_TYPES, true)) {
                $add('ledger', "Ledger entry {$entry->public_id} has unknown account_type {$entry->account_type}.");
            }

            if (! in_array($entry->direction, self::LEDGER_DIRECTIONS, true)) {
                $add('ledger', "Ledger entry {$entry->public_id} has unknown direction {$entry->direction}.");
            }

            $amount = (int) $entry->amount_minor;

            if ($amount <= 0) {
                $add('ledger', "Ledger entry {$entry->public_id} has non-positive amount {$entry->amount_minor}.");
            }

            if ($entry->direction === 'debit') {
                $totalDebits += $amount;
            } elseif ($entry->direction === 'credit') {
                $totalCredits += $amount;
            }
        }

        if ($totalDebits !== $totalCredits) {
            $add(
                'ledger',
                "Global ledger is unbalanced: debits={$totalDebits}, credits={$totalCredits}.",
            );
        }
    }

    /**
     * @param  Collection<int, object>  $escrows
     * @param  Collection<int, object>  $deals
     * @param  Collection<int, object>  $wallets
     * @param  Collection<int, bool>  $userIds
     * @param  Collection<int, object>  $transactions
     * @param  callable(string, string): void  $add
     */
    private function checkEscrows(
        Collection $escrows,
        Collection $deals,
        Collection $wallets,
        Collection $userIds,
        Collection $transactions,
        callable $add,
    ): void {
        $transactionsByEscrow = $transactions->groupBy(
            fn ($transaction) => (int) $transaction->deal_escrow_id,
        );

        foreach ($escrows as $escrow) {
            $escrowId = (int) $escrow->id;
            $deal = $deals->get((int) $escrow->deal_id);
            $amount = (int) $escrow->amount_minor;

            if ($deal === null) {
                $add('escrow', "Escrow {$escrow->public_id} references missing deal {$escrow->deal_id}.");
            } else {
                if ($escrow->currency !== $deal->currency) {
                    $add(
                        'escrow',
                        "Escrow {$escrow->public_id} currency {$escrow->currency} "
                        ."does not match deal {$deal->public_id} currency {$deal->currency}.",
                    );
                }

                if ((int) $escrow->funder_id !== (int) $deal->investor_id) {
                    $add(
                        'escrow',
                        "Escrow {$escrow->public_id} funder {$escrow->funder_id} "
                        ."does not match deal {$deal->public_id} investor {$deal->investor_id}.",
                    );
                }

                if ((int) $escrow->beneficiary_id !== (int) $deal->entrepreneur_id) {
                    $add(
                        'escrow',
                        "Escrow {$escrow->public_id} beneficiary {$escrow->beneficiary_id} "
                        ."does not match deal {$deal->public_id} entrepreneur {$deal->entrepreneur_id}.",
                    );
                }

                if ($amount > (int) $deal->proposed_amount_minor) {
                    $add(
                        'escrow',
                        "Escrow {$escrow->public_id} amount {$amount} exceeds deal "
                        ."{$deal->public_id} amount {$deal->proposed_amount_minor}.",
                    );
                }
            }

            foreach (['initiated_by_id', 'funder_id', 'beneficiary_id'] as $column) {
                if (! $userIds->has((int) $escrow->{$column})) {
                    $add('escrow', "Escrow {$escrow->public_id} references missing user in {$column}.");
                }
            }

            if (! in_array($escrow->status, self::ESCROW_STATUSES, true)) {
                $add('escrow', "Escrow {$escrow->public_id} has unknown status {$escrow->status}.");
            }

            if ($amount <= 0) {
                $add('escrow', "Escrow {$escrow->public_id} has non-positive amount {$escrow->amount_minor}.");
            }

            if (! in_array($escrow->currency, self::WALLET_CURRENCIES, true)) {
                $add('escrow', "Escrow {$escrow->public_id} has unsupported currency {$escrow->currency}.");
            }

            /** @var Collection<int, object> $escrowTransactions */
            $escrowTransactions = $transactionsByEscrow->get($escrowId, collect());
            $counts = [
                'escrow_reserve' => $escrowTransactions->where('type', 'escrow_reserve')->count(),
                'escrow_release' => $escrowTransactions->where('type', 'escrow_release')->count(),
                'escrow_refund' => $escrowTransactions->where('type', 'escrow_refund')->count(),
            ];

            $expectedCounts = match ($escrow->status) {
                'pending', 'cancelled' => ['escrow_reserve' => 0, 'escrow_release' => 0, 'escrow_refund' => 0],
                'funded', 'release_requested' => ['escrow_reserve' => 1, 'escrow_release' => 0, 'escrow_refund' => 0],
                'released' => ['escrow_reserve' => 1, 'escrow_release' => 1, 'escrow_refund' => 0],
                'refunded' => ['escrow_reserve' => 1, 'escrow_release' => 0, 'escrow_refund' => 1],
                default => null,
            };

            if ($expectedCounts !== null && $counts !== $expectedCounts) {
                $add(
                    'escrow',
                    "Escrow {$escrow->public_id} with status {$escrow->status} has transaction counts "
                    .json_encode($counts).'; expected '.json_encode($expectedCounts).'.',
                );
            }

            if (in_array($escrow->status, ['funded', 'release_requested'], true)) {
                $fundingWalletExists = $wallets->contains(
                    fn ($wallet) => (int) $wallet->user_id === (int) $escrow->funder_id
                        && $wallet->currency === $escrow->currency,
                );

                if (! $fundingWalletExists) {
                    $add(
                        'escrow',
                        "Active escrow {$escrow->public_id} has no controlled funder wallet in {$escrow->currency}.",
                    );
                }
            }
        }
    }
}
