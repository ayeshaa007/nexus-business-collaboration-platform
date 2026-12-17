<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Fixed-precision money helpers.
 *
 * Amounts are stored as integer minor units so that no floating point value
 * ever touches the database or the API.
 */
final class Money
{
    public static function toMinorUnits(string|int|float $amount, int $scale = 2): int
    {
        $value = trim((string) $amount);

        if ($value === '' || ! preg_match('/^\d{1,12}(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('The amount must be a positive decimal number.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        if (strlen($fraction) > $scale) {
            throw new InvalidArgumentException("The amount cannot have more than {$scale} decimal places.");
        }

        $fraction = str_pad($fraction, $scale, '0');

        return (int) ($whole.$fraction);
    }

    public static function fromMinorUnits(int $minorUnits, int $scale = 2): string
    {
        $sign = $minorUnits < 0 ? '-' : '';
        $minorUnits = abs($minorUnits);
        $factor = 10 ** $scale;

        return $sign.intdiv($minorUnits, $factor).'.'.str_pad(
            (string) ($minorUnits % $factor),
            $scale,
            '0',
            STR_PAD_LEFT,
        );
    }
}
