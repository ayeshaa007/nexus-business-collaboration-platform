<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Original foreign keys allowed user, deal, wallet and escrow deletion to
     * cascade through financial records or silently null out audit references.
     *
     * @var array<int, array{table: string, column: string, references: string, action: string}>
     */
    private array $originalForeignKeys = [
        ['table' => 'wallets', 'column' => 'user_id', 'references' => 'users', 'action' => 'cascade'],
        ['table' => 'deal_escrows', 'column' => 'deal_id', 'references' => 'deals', 'action' => 'cascade'],
        ['table' => 'deal_escrows', 'column' => 'initiated_by_id', 'references' => 'users', 'action' => 'cascade'],
        ['table' => 'deal_escrows', 'column' => 'funder_id', 'references' => 'users', 'action' => 'cascade'],
        ['table' => 'deal_escrows', 'column' => 'beneficiary_id', 'references' => 'users', 'action' => 'cascade'],
        ['table' => 'wallet_transactions', 'column' => 'wallet_id', 'references' => 'wallets', 'action' => 'cascade'],
        ['table' => 'wallet_transactions', 'column' => 'deal_id', 'references' => 'deals', 'action' => 'set null'],
        ['table' => 'wallet_transactions', 'column' => 'deal_escrow_id', 'references' => 'deal_escrows', 'action' => 'set null'],
        ['table' => 'ledger_entries', 'column' => 'wallet_transaction_id', 'references' => 'wallet_transactions', 'action' => 'cascade'],
        ['table' => 'escrow_activities', 'column' => 'deal_escrow_id', 'references' => 'deal_escrows', 'action' => 'cascade'],
        ['table' => 'escrow_activities', 'column' => 'actor_id', 'references' => 'users', 'action' => 'set null'],
    ];

    /**
     * @var array<int, string>
     */
    private array $triggers = [
        'wallets_financial_no_update',
        'wallets_financial_no_delete',
        'deal_escrows_financial_no_update',
        'deal_escrows_financial_no_delete',
        'wallet_transactions_financial_no_update',
        'wallet_transactions_financial_no_delete',
        'ledger_entries_financial_no_update',
        'ledger_entries_financial_no_delete',
        'escrow_activities_financial_no_update',
        'escrow_activities_financial_no_delete',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->replaceForeignKeys($this->originalForeignKeys, 'restrict');
        $this->createFinancialProtectionTriggers();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropFinancialProtectionTriggers();

        $hardened = array_map(
            static fn (array $foreignKey): array => [...$foreignKey, 'action' => 'restrict'],
            $this->originalForeignKeys,
        );

        foreach ($this->originalForeignKeys as $index => $foreignKey) {
            $hardened[$index]['action'] = $foreignKey['action'];
        }

        $this->replaceForeignKeys($hardened, null, $this->originalForeignKeys);
    }

    /**
     * Replace existing financial foreign keys with restrictive ones.
     *
     * @param  array<int, array{table: string, column: string, references: string, action: string}>  $expected
     * @param  string|null  $newAction  When null, use each entry's action.
     * @param  array<int, array{table: string, column: string, references: string, action: string}>|null  $desired
     */
    private function replaceForeignKeys(array $expected, ?string $newAction = null, ?array $desired = null): void
    {
        $desired ??= array_map(
            static fn (array $foreignKey): array => [...$foreignKey, 'action' => $newAction ?? $foreignKey['action']],
            $expected,
        );

        foreach ($expected as $foreignKey) {
            Schema::table($foreignKey['table'], function (Blueprint $table) use ($foreignKey): void {
                $table->dropForeign([$foreignKey['column']]);
            });
        }

        foreach ($desired as $foreignKey) {
            Schema::table($foreignKey['table'], function (Blueprint $table) use ($foreignKey): void {
                $definition = $table->foreign($foreignKey['column'])
                    ->references('id')
                    ->on($foreignKey['references']);

                match ($foreignKey['action']) {
                    'cascade' => $definition->cascadeOnDelete(),
                    'set null' => $definition->nullOnDelete(),
                    default => $definition->restrictOnDelete(),
                };
            });
        }
    }

    private function createFinancialProtectionTriggers(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $this->createSqliteTriggers();

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $this->createMySqlTriggers();

            return;
        }

        throw new RuntimeException("Financial integrity triggers are not supported for the {$driver} database driver.");
    }

    private function dropFinancialProtectionTriggers(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach ($this->triggers as $trigger) {
            if ($driver === 'sqlite') {
                DB::unprepared("DROP TRIGGER IF EXISTS \"{$trigger}\"");
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::unprepared("DROP TRIGGER IF EXISTS `{$trigger}`");
            }
        }
    }

    private function createSqliteTriggers(): void
    {
        $walletCondition = 'OLD.user_id <> NEW.user_id OR OLD.currency <> NEW.currency';
        $escrowCondition = implode(' OR ', array_map(
            static fn (string $column): string => "OLD.{$column} <> NEW.{$column}",
            ['deal_id', 'initiated_by_id', 'funder_id', 'beneficiary_id', 'amount_minor', 'currency'],
        ));

        $statements = [
            "CREATE TRIGGER \"wallets_financial_no_update\" BEFORE UPDATE ON \"wallets\" WHEN {$walletCondition} BEGIN SELECT RAISE(ABORT, 'Wallet owner and currency are immutable.'); END",
            "CREATE TRIGGER \"wallets_financial_no_delete\" BEFORE DELETE ON \"wallets\" BEGIN SELECT RAISE(ABORT, 'Wallets cannot be deleted.'); END",
            "CREATE TRIGGER \"deal_escrows_financial_no_update\" BEFORE UPDATE ON \"deal_escrows\" WHEN {$escrowCondition} BEGIN SELECT RAISE(ABORT, 'Escrow financial terms are immutable after creation.'); END",
            "CREATE TRIGGER \"deal_escrows_financial_no_delete\" BEFORE DELETE ON \"deal_escrows\" BEGIN SELECT RAISE(ABORT, 'Escrows cannot be deleted.'); END",
            "CREATE TRIGGER \"wallet_transactions_financial_no_update\" BEFORE UPDATE ON \"wallet_transactions\" BEGIN SELECT RAISE(ABORT, 'Wallet transactions are immutable.'); END",
            "CREATE TRIGGER \"wallet_transactions_financial_no_delete\" BEFORE DELETE ON \"wallet_transactions\" BEGIN SELECT RAISE(ABORT, 'Wallet transactions cannot be deleted.'); END",
            "CREATE TRIGGER \"ledger_entries_financial_no_update\" BEFORE UPDATE ON \"ledger_entries\" BEGIN SELECT RAISE(ABORT, 'Ledger entries are immutable.'); END",
            "CREATE TRIGGER \"ledger_entries_financial_no_delete\" BEFORE DELETE ON \"ledger_entries\" BEGIN SELECT RAISE(ABORT, 'Ledger entries cannot be deleted.'); END",
            "CREATE TRIGGER \"escrow_activities_financial_no_update\" BEFORE UPDATE ON \"escrow_activities\" BEGIN SELECT RAISE(ABORT, 'Escrow activities are immutable.'); END",
            "CREATE TRIGGER \"escrow_activities_financial_no_delete\" BEFORE DELETE ON \"escrow_activities\" BEGIN SELECT RAISE(ABORT, 'Escrow activities cannot be deleted.'); END",
        ];

        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }

    private function createMySqlTriggers(): void
    {
        $statements = [
            "CREATE TRIGGER `wallets_financial_no_update` BEFORE UPDATE ON `wallets` FOR EACH ROW BEGIN IF OLD.user_id <> NEW.user_id OR OLD.currency <> NEW.currency THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet owner and currency are immutable.'; END IF; END",
            "CREATE TRIGGER `wallets_financial_no_delete` BEFORE DELETE ON `wallets` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallets cannot be deleted.'",
            "CREATE TRIGGER `deal_escrows_financial_no_update` BEFORE UPDATE ON `deal_escrows` FOR EACH ROW BEGIN IF OLD.deal_id <> NEW.deal_id OR OLD.initiated_by_id <> NEW.initiated_by_id OR OLD.funder_id <> NEW.funder_id OR OLD.beneficiary_id <> NEW.beneficiary_id OR OLD.amount_minor <> NEW.amount_minor OR OLD.currency <> NEW.currency THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escrow financial terms are immutable after creation.'; END IF; END",
            "CREATE TRIGGER `deal_escrows_financial_no_delete` BEFORE DELETE ON `deal_escrows` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escrows cannot be deleted.'",
            "CREATE TRIGGER `wallet_transactions_financial_no_update` BEFORE UPDATE ON `wallet_transactions` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions are immutable.'",
            "CREATE TRIGGER `wallet_transactions_financial_no_delete` BEFORE DELETE ON `wallet_transactions` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet transactions cannot be deleted.'",
            "CREATE TRIGGER `ledger_entries_financial_no_update` BEFORE UPDATE ON `ledger_entries` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ledger entries are immutable.'",
            "CREATE TRIGGER `ledger_entries_financial_no_delete` BEFORE DELETE ON `ledger_entries` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ledger entries cannot be deleted.'",
            "CREATE TRIGGER `escrow_activities_financial_no_update` BEFORE UPDATE ON `escrow_activities` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escrow activities are immutable.'",
            "CREATE TRIGGER `escrow_activities_financial_no_delete` BEFORE DELETE ON `escrow_activities` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Escrow activities cannot be deleted.'",
        ];

        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }
};
