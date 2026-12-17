<?php

namespace App\Services;

use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WalletTransaction;
use App\Support\Money;

class WalletNotificationService
{
    public function deposit(User $user, WalletTransaction $transaction): void
    {
        $this->create($user, $transaction, 'wallet_deposit', 'Simulated deposit recorded');
    }

    public function withdrawal(User $user, WalletTransaction $transaction): void
    {
        $this->create($user, $transaction, 'wallet_withdrawal', 'Simulated withdrawal recorded');
    }

    private function create(
        User $user,
        WalletTransaction $transaction,
        string $type,
        string $title,
    ): void {
        $amount = Money::fromMinorUnits($transaction->amount_minor);
        $verb = $transaction->type === WalletTransactionType::Deposit ? 'deposit' : 'withdrawal';

        UserNotification::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'dedupe_key' => 'wallet:'.$transaction->public_id.':'.$user->id,
            ],
            [
                'actor_id' => null,
                'type' => $type,
                'title' => $title,
                'message' => "A simulated {$verb} of {$amount} {$transaction->currency} was recorded. This is test money only.",
                'data' => [
                    'walletId' => $transaction->wallet->public_id ?? null,
                    'transactionId' => $transaction->public_id,
                    'amount' => $amount,
                    'amountMinor' => $transaction->amount_minor,
                    'currency' => $transaction->currency,
                    'simulated' => true,
                ],
            ],
        );
    }
}
