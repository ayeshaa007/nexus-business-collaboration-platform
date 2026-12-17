<?php

namespace Tests\Feature;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\EscrowActivityAction;
use App\Enums\WalletCurrency;
use App\Models\Deal;
use App\Models\EscrowActivity;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\EscrowService;
use App\Services\WalletService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class FinancialIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_blocks_direct_tampering_with_ledger_transactions_and_wallets(): void
    {
        $user = User::factory()->entrepreneur()->create();
        $wallet = app(WalletService::class)->walletFor($user, WalletCurrency::USD);
        $transaction = app(WalletService::class)->deposit(
            $user,
            WalletCurrency::USD,
            25_000,
            'integrity-deposit-key',
        );
        $entry = LedgerEntry::query()->where('wallet_transaction_id', $transaction->id)->firstOrFail();

        $this->assertDatabaseUpdateFails(
            'wallet_transactions',
            ['id' => $transaction->id],
            ['amount_minor' => 1],
        );
        $this->assertDatabaseDeleteFails('wallet_transactions', ['id' => $transaction->id]);
        $this->assertDatabaseUpdateFails(
            'ledger_entries',
            ['id' => $entry->id],
            ['amount_minor' => 1],
        );
        $this->assertDatabaseDeleteFails('ledger_entries', ['id' => $entry->id]);
        $this->assertDatabaseUpdateFails(
            'wallets',
            ['id' => $wallet->id],
            ['user_id' => User::factory()->investor()->create()->id],
        );
        $this->assertDatabaseUpdateFails(
            'wallets',
            ['id' => $wallet->id],
            ['currency' => WalletCurrency::EUR->value],
        );
        $this->assertDatabaseDeleteFails('wallets', ['id' => $wallet->id]);

        $this->assertSame(25_000, (int) $transaction->fresh()->amount_minor);
        $this->assertSame(25_000, (int) $entry->fresh()->amount_minor);
        $this->assertSame(25_000, (int) $wallet->fresh()->balance_minor);
    }

    public function test_database_blocks_direct_tampering_with_escrow_records(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        $activity = EscrowActivity::query()->where('deal_escrow_id', $escrow->id)->firstOrFail();

        $this->assertDatabaseUpdateFails(
            'deal_escrows',
            ['id' => $escrow->id],
            ['amount_minor' => 1],
        );
        $this->assertDatabaseUpdateFails(
            'deal_escrows',
            ['id' => $escrow->id],
            ['currency' => DealCurrency::EUR->value],
        );
        $this->assertDatabaseUpdateFails(
            'deal_escrows',
            ['id' => $escrow->id],
            ['funder_id' => $entrepreneur->id],
        );
        $this->assertDatabaseDeleteFails('deal_escrows', ['id' => $escrow->id]);
        $this->assertDatabaseUpdateFails(
            'escrow_activities',
            ['id' => $activity->id],
            ['action' => 'tampered'],
        );
        $this->assertDatabaseDeleteFails('escrow_activities', ['id' => $activity->id]);

        $fresh = $escrow->fresh();
        $this->assertSame(100_000, (int) $fresh->amount_minor);
        $this->assertSame($investor->id, (int) $fresh->funder_id);
        $this->assertSame(DealCurrency::USD->value, $fresh->currency);
    }

    public function test_eloquent_models_reject_immutable_updates_and_deletes(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $wallet = Wallet::factory()->forUser($investor)->create();
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        $activity = EscrowActivity::query()->where('deal_escrow_id', $escrow->id)->firstOrFail();

        $this->assertLogicException(
            fn () => $wallet->update(['user_id' => $entrepreneur->id]),
            'immutable',
        );
        $this->assertLogicException(fn () => $wallet->delete(), 'cannot be deleted');

        foreach ([
            ['funder_id' => $entrepreneur->id],
            ['beneficiary_id' => $investor->id],
            ['initiated_by_id' => $investor->id],
        ] as $changes) {
            $this->assertLogicException(
                fn () => $escrow->fresh()->update($changes),
                'immutable',
            );
        }

        $this->assertLogicException(fn () => $escrow->delete(), 'cannot be deleted');
        $this->assertLogicException(
            fn () => $activity->update(['action' => EscrowActivityAction::Cancelled]),
            'immutable',
        );
        $this->assertLogicException(fn () => $activity->delete(), 'cannot be deleted');
    }

    public function test_deleting_parent_records_is_restricted_and_preserves_audit_links(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $wallet = app(WalletService::class)->walletFor($investor, WalletCurrency::USD);
        app(WalletService::class)->deposit(
            $investor,
            WalletCurrency::USD,
            100_000,
            'parent-delete-deposit-key',
        );
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        app(EscrowService::class)->fund($escrow, $investor, 'parent-delete-fund-key');

        $transaction = WalletTransaction::query()->where('type', 'escrow_reserve')->firstOrFail();
        $activity = EscrowActivity::query()->where('deal_escrow_id', $escrow->id)->orderByDesc('id')->firstOrFail();

        $this->assertDatabaseDeleteFails('deal_escrows', ['id' => $escrow->id]);
        $this->assertDatabaseDeleteFails('deals', ['id' => $deal->id]);
        $this->assertDatabaseDeleteFails('wallets', ['id' => $wallet->id]);
        $this->assertDatabaseDeleteFails('users', ['id' => $investor->id]);
        $this->assertDatabaseDeleteFails('users', ['id' => $entrepreneur->id]);

        $this->assertDatabaseHas('deals', ['id' => $deal->id]);
        $this->assertDatabaseHas('deal_escrows', ['id' => $escrow->id, 'deal_id' => $deal->id]);
        $this->assertDatabaseHas('wallets', ['id' => $wallet->id, 'user_id' => $investor->id]);

        $freshTransaction = $transaction->fresh();
        $this->assertSame($deal->id, (int) $freshTransaction->deal_id);
        $this->assertSame($escrow->id, (int) $freshTransaction->deal_escrow_id);
        $this->assertSame($investor->id, (int) $activity->fresh()->actor_id);
    }

    public function test_escrow_activity_actor_reference_is_preserved_when_user_delete_is_attempted(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        $activity = EscrowActivity::query()->where('deal_escrow_id', $escrow->id)->firstOrFail();

        $this->assertSame($entrepreneur->id, (int) $activity->actor_id);

        $this->assertDatabaseDeleteFails('users', ['id' => $entrepreneur->id]);

        $this->assertSame($entrepreneur->id, (int) $activity->fresh()->actor_id);
        $this->assertSame($deal->id, (int) $deal->fresh()->id);
        $this->assertSame($investor->id, (int) $escrow->fresh()->funder_id);
    }

    private function assertDatabaseUpdateFails(string $table, array $where, array $values): void
    {
        try {
            DB::table($table)->where($where)->update($values);
            $this->fail("Direct update of {$table} should have been rejected.");
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    private function assertDatabaseDeleteFails(string $table, array $where): void
    {
        try {
            DB::table($table)->where($where)->delete();
            $this->fail("Direct delete of {$table} should have been rejected.");
        } catch (QueryException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    private function assertLogicException(callable $callback, string $messagePart): void
    {
        try {
            $callback();
            $this->fail('Expected a LogicException to be thrown.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString($messagePart, $exception->getMessage());
        }
    }

    /**
     * @return array{0: Deal, 1: User, 2: User}
     */
    private function acceptedDeal(int $amountMinor = 100_000): array
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'proposed_amount_minor' => $amountMinor,
            'currency' => DealCurrency::USD,
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
        ]);

        return [$deal, $entrepreneur, $investor];
    }
}
