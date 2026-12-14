<?php

namespace App\Enums;

enum LedgerAccountType: string
{
    case Wallet = 'wallet';
    case Escrow = 'escrow';
    case System = 'system';
}
