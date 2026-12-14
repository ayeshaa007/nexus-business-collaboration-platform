<?php

namespace App\Enums;

enum WalletTransactionStatus: string
{
    case Completed = 'completed';
    case Pending = 'pending';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::Pending => 'Pending',
            self::Failed => 'Failed',
        };
    }
}
