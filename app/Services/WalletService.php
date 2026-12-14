<?php

namespace App\Services;

use App\Enums\LedgerAccountType;
use App\Enums\WalletCurrency;
use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WalletService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly WalletNotificationService $notifications,
    ) {}

    public function walletFor(User $user, WalletCurrency $currency = WalletCurrency::USD): Wallet
    {
        $this->assertEligible($user);

        return DB::transaction(function () use ($user, $currency): Wallet {
            // Serialise wallet creation for this user to avoid duplicate rows.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            /** @var Wallet|null $wallet */
            $wallet = Wallet::query()
                ->where('user_id', $user->id)
                ->where('currency', $currency->value)
                ->lockForUpdate()
                ->first();

            if ($wallet !== null) {
                return $wallet;
            }

            return Wallet::query()->create([
                'user_id' => $user->id,
                'currency' => $currency,
                'balance_minor' => 0,
                'reserved_minor' => 0,
            ]);
        });
    }

    public function deposit(
        User $user,
        WalletCurrency $currency,
        int $amountMinor,
        string $idempotencyKey,
        ?string $note = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($user, $currency, $amountMinor, $idempotencyKey, $note): WalletTransaction {
            $wallet = $this->walletFor($user, $currency);
            $wallet = $this->lockWallet($wallet);

            $existing = $this->existingTransaction(
                $wallet,
                $idempotencyKey,
                WalletTransactionType::Deposit,
                $amountMinor,
            );

            if ($existing !== null) {
                return $existing;
            }

            $wallet->balance_minor += $amountMinor;
            $wallet->save();

            $transaction = $this->ledger->record(
                wallet: $wallet,
                type: WalletTransactionType::Deposit,
                amountMinor: $amountMinor,
                description: $note ?: 'Simulated test deposit',
                counterAccountType: LedgerAccountType::System,
                counterAccountKey: 'system:deposits',
                idempotencyKey: $idempotencyKey,
                metadata: ['channel' => 'simulated'],
            );

            $this->notifications->deposit($user, $transaction);

            return $transaction;
        });
    }

    public function withdraw(
        User $user,
        WalletCurrency $currency,
        int $amountMinor,
        string $idempotencyKey,
        ?string $note = null,
    ): WalletTransaction {
        return DB::transaction(function () use ($user, $currency, $amountMinor, $idempotencyKey, $note): WalletTransaction {
            $wallet = $this->walletFor($user, $currency);
            $wallet = $this->lockWallet($wallet);

            $existing = $this->existingTransaction(
                $wallet,
                $idempotencyKey,
                WalletTransactionType::Withdrawal,
                $amountMinor,
            );

            if ($existing !== null) {
                return $existing;
            }

            if ($wallet->balance_minor < $amountMinor) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient available simulated funds for this withdrawal.',
                ]);
            }

            $wallet->balance_minor -= $amountMinor;
            $wallet->save();

            $transaction = $this->ledger->record(
                wallet: $wallet,
                type: WalletTransactionType::Withdrawal,
                amountMinor: $amountMinor,
                description: $note ?: 'Simulated test withdrawal',
                counterAccountType: LedgerAccountType::System,
                counterAccountKey: 'system:withdrawals',
                idempotencyKey: $idempotencyKey,
                metadata: ['channel' => 'simulated'],
            );

            $this->notifications->withdrawal($user, $transaction);

            return $transaction;
        });
    }

    public function assertEligible(User $user): void
    {
        if ($user->isAdmin()) {
            throw new AuthorizationException('Administrator accounts cannot access simulated wallets.');
        }
    }

    public function lockWallet(Wallet $wallet): Wallet
    {
        return Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
    }

    public function lockWalletForUser(int $userId, string $currency): ?Wallet
    {
        return Wallet::query()
            ->where('user_id', $userId)
            ->where('currency', $currency)
            ->lockForUpdate()
            ->first();
    }

    private function existingTransaction(
        Wallet $wallet,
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

        if ($existing->type === $type && $existing->amount_minor === $amountMinor) {
            return $existing;
        }

        throw new HttpException(409, 'This idempotency key was already used for a different financial operation.');
    }
}
