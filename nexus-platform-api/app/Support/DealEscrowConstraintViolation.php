<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Identifies duplicate-key errors raised specifically by the
 * `deal_escrows.deal_id` unique index, without hiding other integrity errors.
 */
final class DealEscrowConstraintViolation
{
    public const DUPLICATE_DEAL_INDEX = 'deal_escrows_deal_id_unique';

    public static function isDuplicateDeal(UniqueConstraintViolationException $exception): bool
    {
        if (is_string($exception->index) && $exception->index !== '') {
            $index = strtolower($exception->index);
            $separator = strrpos($index, '.');

            if ($separator !== false) {
                $index = substr($index, $separator + 1);
            }

            $index = trim($index, "`\"'");

            return $index === self::DUPLICATE_DEAL_INDEX;
        }

        $message = self::message($exception);

        if ($exception->columns !== []) {
            $columns = array_map(
                static fn (mixed $column): string => strtolower(trim((string) $column, " `\"'")),
                $exception->columns,
            );

            if ($columns !== ['deal_id']) {
                return false;
            }
        }

        return self::messageTargetsDealId($message);
    }

    private static function messageTargetsDealId(string $message): bool
    {
        $index = self::DUPLICATE_DEAL_INDEX;

        return (bool) preg_match('/UNIQUE constraint failed:\s*deal_escrows\.deal_id\b/i', $message)
            || (bool) preg_match('/duplicate key value violates unique constraint ["\']?'.$index.'["\']?/i', $message)
            || (bool) preg_match('/duplicate entry .*? for key ["\'`]?(?:[^"\'`]*\.)?'.$index.'["\'`]?/i', $message)
            || (bool) preg_match('/violation of (?:unique key|unique index) ["\'`]?(?:[^"\'`]*\.)?'.$index.'["\'`]?/i', $message);
    }

    private static function message(UniqueConstraintViolationException $exception): string
    {
        $previous = $exception->getPrevious();

        return $previous !== null
            ? $previous->getMessage().' '.$exception->getMessage()
            : $exception->getMessage();
    }
}
