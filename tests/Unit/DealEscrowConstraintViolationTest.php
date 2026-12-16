<?php

namespace Tests\Unit;

use App\Support\DealEscrowConstraintViolation;
use Illuminate\Database\UniqueConstraintViolationException;
use PDOException;
use PHPUnit\Framework\TestCase;

class DealEscrowConstraintViolationTest extends TestCase
{
    public function test_mysql_parsed_deal_id_index_is_recognised(): void
    {
        $exception = $this->violation(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key 'deal_escrows.deal_escrows_deal_id_unique'",
            'deal_escrows_deal_id_unique',
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_table_prefixed_index_name_is_recognised(): void
    {
        $exception = $this->violation(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key 'deal_escrows.deal_escrows_deal_id_unique'",
            'deal_escrows.deal_escrows_deal_id_unique',
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_mysql_message_fallback_is_recognised_without_parsed_index(): void
    {
        $exception = $this->violation(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key 'deal_escrows.deal_escrows_deal_id_unique'",
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_postgres_parsed_deal_id_constraint_is_recognised(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "deal_escrows_deal_id_unique"',
            'deal_escrows_deal_id_unique',
            ['deal_id'],
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_postgres_message_fallback_is_recognised_without_parsed_details(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "deal_escrows_deal_id_unique"',
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_sqlite_parsed_columns_and_message_are_recognised(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: deal_escrows.deal_id',
            null,
            ['deal_id'],
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_sqlite_message_fallback_is_recognised_without_parsed_details(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: deal_escrows.deal_id',
        );

        $this->assertTrue(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_other_mysql_unique_index_is_not_translated(): void
    {
        $exception = $this->violation(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'x' for key 'deal_escrows.deal_escrows_public_id_unique'",
            'deal_escrows_public_id_unique',
        );

        $this->assertFalse(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_other_postgres_unique_constraint_is_not_translated(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "deal_escrows_public_id_unique"',
            'deal_escrows_public_id_unique',
            ['public_id'],
        );

        $this->assertFalse(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_other_sqlite_unique_column_is_not_translated(): void
    {
        $exception = $this->violation(
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: deal_escrows.public_id',
            null,
            ['public_id'],
        );

        $this->assertFalse(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_unrelated_index_with_deal_id_like_message_on_other_table_is_not_translated(): void
    {
        $exception = $this->violation(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1' for key 'deals.deals_slug_unique'",
            'deals_slug_unique',
        );

        $this->assertFalse(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    public function test_empty_details_are_not_translated(): void
    {
        $exception = $this->violation('SQLSTATE[HY000]: General error');

        $this->assertFalse(DealEscrowConstraintViolation::isDuplicateDeal($exception));
    }

    /**
     * @param  list<string>  $columns
     */
    private function violation(string $message, ?string $index = null, array $columns = []): UniqueConstraintViolationException
    {
        $exception = new UniqueConstraintViolationException(
            'mysql',
            'insert into `deal_escrows` (`deal_id`) values (?)',
            [1],
            new PDOException($message, 0),
        );

        return $exception->setIndex($index)->setColumns($columns);
    }
}
