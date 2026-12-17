<?php

namespace Tests\Feature;

use App\Enums\LedgerEntryDirection;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/wallet')->assertUnauthorized();
        $this->getJson('/api/v1/wallet/transactions')->assertUnauthorized();
        $this->postJson('/api/v1/wallet/deposits', [])->assertUnauthorized();
        $this->postJson('/api/v1/wallet/withdrawals', [])->assertUnauthorized();
    }

    public function test_wallets_are_provisioned_for_eligible_users_and_admins_are_excluded(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.balance', '0.00')
            ->assertJsonPath('data.reserved', '0.00')
            ->assertJsonPath('data.total', '0.00')
            ->assertJsonPath('data.isSimulated', true)
            ->assertJsonPath('data.permissions.deposit', true)
            ->assertJsonPath('data.availableCurrencies', ['USD']);

        $this->actingAs($investor)->getJson('/api/v1/wallet')->assertOk();

        $this->assertDatabaseHas('wallets', ['user_id' => $entrepreneur->id, 'currency' => 'USD']);
        $this->assertDatabaseHas('wallets', ['user_id' => $investor->id, 'currency' => 'USD']);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/v1/wallet')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/wallet/transactions')->assertForbidden();
    }

    public function test_simulated_deposit_and_withdrawal_update_balances_and_post_balanced_ledgers(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $deposit = $this->actingAs($user)
            ->postJson('/api/v1/wallet/deposits', [
                'amount' => '250.50',
                'currency' => 'USD',
                'note' => 'Simulated seed funds',
                'idempotencyKey' => 'deposit-key-0001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.wallet.balance', '250.50')
            ->assertJsonPath('data.wallet.reserved', '0.00')
            ->assertJsonPath('data.transaction.type', 'deposit')
            ->assertJsonPath('data.transaction.amount', '250.50')
            ->assertJsonPath('data.transaction.status', 'completed')
            ->assertJsonPath('data.transaction.isSimulated', true);

        $depositTransaction = WalletTransaction::query()
            ->where('public_id', $deposit->json('data.transaction.id'))
            ->firstOrFail();

        $this->assertLedgerBalanced($depositTransaction, 'system:deposits');
        $this->assertSame(25_050, $depositTransaction->amount_minor);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'wallet_deposit',
        ]);

        $withdrawal = $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', [
                'amount' => '100.25',
                'currency' => 'USD',
                'idempotencyKey' => 'withdrawal-key-0001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.wallet.balance', '150.25')
            ->assertJsonPath('data.transaction.type', 'withdrawal');

        $withdrawalTransaction = WalletTransaction::query()
            ->where('public_id', $withdrawal->json('data.transaction.id'))
            ->firstOrFail();

        $this->assertLedgerBalanced($withdrawalTransaction, 'system:withdrawals');

        $this->actingAs($user)
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.balance', '150.25');

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $user->id,
            'type' => 'wallet_withdrawal',
        ]);
    }

    public function test_withdrawals_cannot_exceed_available_funds_or_create_negative_balances(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $this->actingAs($user)->postJson('/api/v1/wallet/deposits', [
            'amount' => '25.00',
            'currency' => 'USD',
            'idempotencyKey' => 'deposit-key-0002',
        ])->assertCreated();

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', [
                'amount' => '30.00',
                'currency' => 'USD',
                'idempotencyKey' => 'withdrawal-key-0002',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $wallet = Wallet::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(2_500, $wallet->balance_minor);
        $this->assertSame(0, $wallet->reserved_minor);

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', [
                'amount' => '0.00',
                'currency' => 'USD',
                'idempotencyKey' => 'withdrawal-key-0003',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', [
                'amount' => '10.001',
                'currency' => 'USD',
                'idempotencyKey' => 'withdrawal-key-0004',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', [
                'amount' => '10.00',
                'currency' => 'USD',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotencyKey');
    }

    public function test_duplicate_deposits_and_withdrawals_are_idempotent(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $payload = [
            'amount' => '40.00',
            'currency' => 'USD',
            'idempotencyKey' => 'repeated-deposit-key',
        ];

        $first = $this->actingAs($user)
            ->postJson('/api/v1/wallet/deposits', $payload)
            ->assertCreated();

        $second = $this->actingAs($user)
            ->postJson('/api/v1/wallet/deposits', $payload)
            ->assertCreated();

        $this->assertSame(
            $first->json('data.transaction.id'),
            $second->json('data.transaction.id'),
        );
        $this->assertSame(1, WalletTransaction::query()->count());
        $this->assertSame(4_000, Wallet::query()->where('user_id', $user->id)->value('balance_minor'));
        $this->assertSame(2, LedgerEntry::query()->count());

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/deposits', [
                'amount' => '41.00',
                'currency' => 'USD',
                'idempotencyKey' => 'repeated-deposit-key',
            ])
            ->assertStatus(409);

        $withdrawPayload = [
            'amount' => '10.00',
            'currency' => 'USD',
            'idempotencyKey' => 'repeated-withdrawal-key',
        ];

        $withdrawFirst = $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', $withdrawPayload)
            ->assertCreated();
        $withdrawSecond = $this->actingAs($user)
            ->postJson('/api/v1/wallet/withdrawals', $withdrawPayload)
            ->assertCreated();

        $this->assertSame(
            $withdrawFirst->json('data.transaction.id'),
            $withdrawSecond->json('data.transaction.id'),
        );
        $this->assertSame(3_000, Wallet::query()->where('user_id', $user->id)->value('balance_minor'));
    }

    public function test_transactions_are_scoped_to_the_authenticated_wallet_and_filterable(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $other = User::factory()->investor()->create();

        $this->actingAs($owner)->postJson('/api/v1/wallet/deposits', [
            'amount' => '10.00',
            'currency' => 'USD',
            'idempotencyKey' => 'owner-deposit-key',
        ])->assertCreated();

        $this->actingAs($other)->postJson('/api/v1/wallet/deposits', [
            'amount' => '20.00',
            'currency' => 'USD',
            'idempotencyKey' => 'other-deposit-key',
        ])->assertCreated();

        $this->actingAs($owner)
            ->getJson('/api/v1/wallet/transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', '10.00')
            ->assertJsonPath('meta.pagination.total', 1);

        $this->actingAs($owner)
            ->getJson('/api/v1/wallet/transactions?type=withdrawal')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($owner)
            ->getJson('/api/v1/wallet/transactions?type=deposit&status=completed')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($owner)
            ->getJson('/api/v1/wallet/transactions?from='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_wallet_currencies_are_isolated_and_supported(): void
    {
        $user = User::factory()->investor()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/wallet/deposits', [
                'amount' => '75.00',
                'currency' => 'EUR',
                'idempotencyKey' => 'eur-deposit-key',
            ])
            ->assertCreated()
            ->assertJsonPath('data.wallet.currency', 'EUR')
            ->assertJsonPath('data.wallet.balance', '75.00');

        $this->actingAs($user)
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.balance', '0.00');

        $this->actingAs($user)
            ->getJson('/api/v1/wallet?currency=EUR')
            ->assertOk()
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.balance', '75.00');

        $this->actingAs($user)
            ->getJson('/api/v1/wallet?currency=JPY')
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency');
    }

    public function test_multiple_wallet_locks_are_acquired_in_canonical_user_order(): void
    {
        $first = User::factory()->entrepreneur()->create();
        $second = User::factory()->investor()->create();
        $third = User::factory()->entrepreneur()->create();

        $firstWallet = Wallet::factory()->forUser($first)->create();
        $secondWallet = Wallet::factory()->forUser($second)->create();
        $thirdWallet = Wallet::factory()->forUser($third)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $wallets = app(WalletService::class)->lockWalletsForUsers(
            [$third->id, $first->id, $second->id, $third->id],
            'USD',
        );

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([$first->id, $second->id, $third->id], array_keys($wallets));
        $this->assertTrue($wallets[$first->id]->is($firstWallet));
        $this->assertTrue($wallets[$second->id]->is($secondWallet));
        $this->assertTrue($wallets[$third->id]->is($thirdWallet));

        $this->assertSame(
            [$first->id, $second->id, $third->id],
            $this->queryBindingSequence($log, 'from "users" where "users"."id" = ?'),
        );
        $this->assertSame(
            [$first->id, $second->id, $third->id],
            $this->queryBindingSequence($log, 'from "wallets" where "user_id" = ?'),
        );
    }

    public function test_multiple_wallet_locks_do_not_create_missing_wallets(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $missing = User::factory()->investor()->create();
        $wallet = Wallet::factory()->forUser($owner)->create();

        $wallets = app(WalletService::class)->lockWalletsForUsers([$missing->id, $owner->id], 'USD');

        $this->assertTrue($wallets[$owner->id]->is($wallet));
        $this->assertNull($wallets[$missing->id]);
        $this->assertDatabaseMissing('wallets', ['user_id' => $missing->id]);
    }

    public function test_wallet_creation_locks_the_user_before_inserting_the_wallet(): void
    {
        $user = User::factory()->entrepreneur()->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $wallet = app(WalletService::class)->lockOrCreateWalletForUser($user->id, 'USD');

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $userLockIndex = $this->firstQueryIndex(
            $log,
            'from "users" where "users"."id" = ?',
            $user->id,
        );
        $walletInsertIndex = $this->firstQueryIndex($log, 'insert into "wallets"');

        $this->assertNotNull($userLockIndex);
        $this->assertNotNull($walletInsertIndex);
        $this->assertLessThan($walletInsertIndex, $userLockIndex);
        $this->assertSame($user->id, $wallet->user_id);
        $this->assertSame(0, $wallet->balance_minor);
        $this->assertSame(0, $wallet->reserved_minor);
    }

    public function test_wallet_transactions_are_immutable(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/wallet/deposits', [
            'amount' => '5.00',
            'currency' => 'USD',
            'idempotencyKey' => 'immutable-key',
        ])->assertCreated();

        $transaction = WalletTransaction::query()
            ->where('public_id', $response->json('data.transaction.id'))
            ->firstOrFail();

        try {
            $transaction->update(['description' => 'tampered']);
            $this->fail('Wallet transactions should not be mutable.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $entry = $transaction->ledgerEntries()->firstOrFail();

        try {
            $entry->update(['amount_minor' => 1]);
            $this->fail('Ledger entries should not be mutable.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }
    }

    /**
     * @param  array<int, array{query: string, bindings: array<int, mixed>, time?: float}>  $log
     * @return list<int>
     */
    private function queryBindingSequence(array $log, string $needle): array
    {
        return collect($log)
            ->filter(fn (array $entry): bool => str_contains(
                str_replace('`', '"', (string) $entry['query']),
                $needle,
            ))
            ->map(fn (array $entry): int => (int) ($entry['bindings'][0] ?? 0))
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{query: string, bindings: array<int, mixed>, time?: float}>  $log
     */
    private function firstQueryIndex(array $log, string $needle, ?int $binding = null): ?int
    {
        foreach ($log as $index => $entry) {
            if (! str_contains(str_replace('`', '"', (string) $entry['query']), $needle)) {
                continue;
            }

            if ($binding !== null && (int) ($entry['bindings'][0] ?? 0) !== $binding) {
                continue;
            }

            return $index;
        }

        return null;
    }

    private function assertLedgerBalanced(WalletTransaction $transaction, string $counterAccountKey): void
    {
        $entries = $transaction->ledgerEntries()->get();

        $this->assertCount(2, $entries);

        $debits = $entries
            ->filter(fn (LedgerEntry $entry): bool => $entry->direction === LedgerEntryDirection::Debit)
            ->sum('amount_minor');
        $credits = $entries
            ->filter(fn (LedgerEntry $entry): bool => $entry->direction === LedgerEntryDirection::Credit)
            ->sum('amount_minor');

        $this->assertSame($transaction->amount_minor, $debits);
        $this->assertSame($transaction->amount_minor, $credits);
        $this->assertTrue($entries->contains(fn (LedgerEntry $entry): bool => $entry->account_key === $counterAccountKey));
        $this->assertTrue($entries->contains(fn (LedgerEntry $entry): bool => $entry->account_key === 'wallet:'.$transaction->wallet_id));
    }
}
