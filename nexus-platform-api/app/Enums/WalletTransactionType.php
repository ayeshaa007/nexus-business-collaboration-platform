<?php

namespace App\Enums;

enum WalletTransactionType: string
{
    case Deposit = 'deposit';
    case Withdrawal = 'withdrawal';
    case EscrowReserve = 'escrow_reserve';
    case EscrowRelease = 'escrow_release';
    case EscrowRefund = 'escrow_refund';

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Simulated deposit',
            self::Withdrawal => 'Simulated withdrawal',
            self::EscrowReserve => 'Escrow reservation',
            self::EscrowRelease => 'Escrow release',
            self::EscrowRefund => 'Escrow refund',
        };
    }

    /**
     * Whether the wallet the transaction is recorded against is credited.
     */
    public function isCredit(): bool
    {
        return in_array($this, [self::Deposit, self::EscrowRelease, self::EscrowRefund], true);
    }

    public function walletDirection(): LedgerEntryDirection
    {
        return $this->isCredit() ? LedgerEntryDirection::Credit : LedgerEntryDirection::Debit;
    }

    public function affectsReservedFunds(): bool
    {
        return in_array($this, [self::EscrowReserve, self::EscrowRelease, self::EscrowRefund], true);
    }
}
