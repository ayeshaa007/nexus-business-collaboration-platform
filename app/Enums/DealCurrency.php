<?php

namespace App\Enums;

enum DealCurrency: string
{
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';

    public function label(): string
    {
        return match ($this) {
            self::USD => 'US Dollar (USD)',
            self::EUR => 'Euro (EUR)',
            self::GBP => 'British Pound (GBP)',
        };
    }

    /**
     * Number of decimal places used by the stored minor units.
     */
    public function scale(): int
    {
        return 2;
    }
}
