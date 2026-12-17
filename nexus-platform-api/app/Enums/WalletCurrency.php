<?php

namespace App\Enums;

enum WalletCurrency: string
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

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $currency): string => $currency->value, self::cases());
    }
}
