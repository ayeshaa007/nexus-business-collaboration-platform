<?php

namespace Tests\Feature;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\EscrowStatus;
use App\Enums\LedgerEntryDirection;
use App\Enums\WalletTransactionType;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class EscrowTest extends TestCase
{
    use RefreshDatabase;

    public function test_escrow_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/escrows')->assertUnauthorized();
        $this->getJson('/api/v1/escrows/anything')->assertUnauthorized();
        $this->postJson('/api/v1/escrows/anything/fund', [])->assertUnauthorized();
        $this->postJson('/api/v1/escrows/anything/request-release')->assertUnauthorized();
        $this->postJson('/api/v1/escrows/anything/release', [])->assertUnauthorized();
        $this->postJson('/api/v1/escrows/anything/refund', [])->assertUnauthorized();
        $this->postJson('/api/v1/escrows/anything/cancel', [])->assertUnauthorized();
        $this->getJson('/api/v1/escrows/anything/activity')->assertUnauthorized();
        $this->postJson('/api/v1/deals/anything/escrow', [])->assertUnauthorized();
    }

    public function test_only_deal_participants_can_create_an_escrow_for_an_accepted_deal(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $outsider = User::factory()->investor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($outsider)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertForbidden();

        $proposed = Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'status' => DealStatus::Proposed,
        ]);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$proposed->public_id}/escrow", [])
            ->assertForbidden();

        $response = $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', '1000.00')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.funder.id', $investor->public_id)
            ->assertJsonPath('data.beneficiary.id', $entrepreneur->public_id)
            ->assertJsonPath('data.initiatedBy.id', $entrepreneur->public_id)
            ->assertJsonPath('data.viewerRole', 'beneficiary')
            ->assertJsonPath('data.isSimulated', true)
            ->assertJsonPath('data.permissions.cancel', true)
            ->assertJsonPath('data.permissions.fund', false);

        $escrowId = $response->json('data.id');

        $this->actingAs($investor)->getJson("/api/v1/escrows/{$escrowId}")->assertOk();
        $this->actingAs($entrepreneur)->getJson("/api/v1/escrows/{$escrowId}")->assertOk();
        $this->actingAs($outsider)->getJson("/api/v1/escrows/{$escrowId}")->assertForbidden();
        $this->actingAs($admin)->getJson("/api/v1/escrows/{$escrowId}")->assertForbidden();

        $this->actingAs($investor)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('deal');
    }

    public function test_escrow_amounts_and_currencies_are_validated_against_the_deal(): void
    {
        [$deal, $entrepreneur] = $this->acceptedDeal();

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [
                'amount' => '500.00',
                'currency' => 'USD',
            ])
            ->assertCreated()
            ->assertJsonPath('data.amount', '500.00');

        $second = $this->acceptedDeal();
        $secondDeal = $second[0];
        $secondEntrepreneur = $second[1];

        $this->actingAs($secondEntrepreneur)
            ->postJson("/api/v1/deals/{$secondDeal->public_id}/escrow", ['amount' => '1000.01'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $third = $this->acceptedDeal();
        $thirdDeal = $third[0];
        $thirdEntrepreneur = $third[1];

        $this->actingAs($thirdEntrepreneur)
            ->postJson("/api/v1/deals/{$thirdDeal->public_id}/escrow", ['currency' => 'EUR'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency');

        $fourth = $this->acceptedDeal();
        $fourthDeal = $fourth[0];
        $fourthEntrepreneur = $fourth[1];

        $this->actingAs($fourthEntrepreneur)
            ->postJson("/api/v1/deals/{$fourthDeal->public_id}/escrow", ['amount' => '0.00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    public function test_only_the_investor_can_fund_and_funding_reserves_funds_atomically(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'fund-key-0001'])
            ->assertForbidden();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'fund-key-0001'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded')
            ->assertJsonPath('data.permissions.fund', false)
            ->assertJsonPath('data.permissions.refund', true)
            ->assertJsonPath('data.permissions.requestRelease', false);

        $wallet->refresh();
        $this->assertSame(0, $wallet->balance_minor);
        $this->assertSame(100_000, $wallet->reserved_minor);

        $transaction = WalletTransaction::query()
            ->where('type', WalletTransactionType::EscrowReserve->value)
            ->firstOrFail();
        $this->assertLedgerBalanced($transaction, 'escrow:'.$transaction->deal_escrow_id);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'escrow_funded',
        ]);
        $this->assertSame(0, $investor->userNotifications()->where('type', 'escrow_funded')->count());

        // Repeating the same idempotent request must not reserve funds twice.
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'fund-key-0001'])
            ->assertOk();
        $wallet->refresh();
        $this->assertSame(0, $wallet->balance_minor);
        $this->assertSame(100_000, $wallet->reserved_minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_reserve')->count());

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'fund-key-0002'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_funding_rejects_missing_wallets_and_insufficient_funds(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'missing-wallet-key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('wallet');

        Wallet::factory()->forUser($investor)->withBalance(50_000)->create();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'insufficient-key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->assertSame(50_000, Wallet::query()->where('user_id', $investor->id)->value('balance_minor'));
    }

    public function test_release_requires_a_beneficiary_request_and_funder_approval(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $this->fund($investor, $escrowId);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'release-key-0001'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertForbidden();

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertOk()
            ->assertJsonPath('data.status', 'release_requested');

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'release-key-0002'])
            ->assertForbidden();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'release-key-0001'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released')
            ->assertJsonPath('data.permissions.release', false);

        $funderWallet = Wallet::query()->where('user_id', $investor->id)->firstOrFail();
        $this->assertSame(0, $funderWallet->balance_minor);
        $this->assertSame(0, $funderWallet->reserved_minor);

        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->firstOrFail();
        $this->assertSame(100_000, $beneficiaryWallet->balance_minor);

        $transaction = WalletTransaction::query()
            ->where('type', WalletTransactionType::EscrowRelease->value)
            ->firstOrFail();
        $this->assertLedgerBalanced($transaction, 'escrow:'.$transaction->deal_escrow_id);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'escrow_released',
        ]);

        // A retried release with the same key is a no-op, not a second payout.
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'release-key-0001'])
            ->assertOk();
        $this->assertSame(100_000, $beneficiaryWallet->fresh()->balance_minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_release')->count());
        $this->assertSame(1, $entrepreneur->userNotifications()->where('type', 'escrow_released')->count());

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'release-key-0003'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_refunds_restore_the_funder_balance_and_cannot_repeat(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $this->fund($investor, $escrowId);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/refund", ['idempotencyKey' => 'refund-key-0001'])
            ->assertForbidden();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/refund", ['idempotencyKey' => 'refund-key-0001'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $wallet->refresh();
        $this->assertSame(100_000, $wallet->balance_minor);
        $this->assertSame(0, $wallet->reserved_minor);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'escrow_refunded',
        ]);

        $transaction = WalletTransaction::query()
            ->where('type', WalletTransactionType::EscrowRefund->value)
            ->firstOrFail();
        $this->assertLedgerBalanced($transaction, 'escrow:'.$transaction->deal_escrow_id);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/refund", ['idempotencyKey' => 'refund-key-0001'])
            ->assertOk();
        $this->assertSame(100_000, $wallet->fresh()->balance_minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_refund')->count());

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/refund", ['idempotencyKey' => 'refund-key-0002'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    public function test_invalid_cancellation_and_terminal_transitions_are_rejected(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/cancel", ['reason' => 'No longer needed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellationReason', 'No longer needed');

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/cancel")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'cancelled-fund-key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        [$fundedDeal, $fundedEntrepreneur, $fundedInvestor] = $this->acceptedDeal();
        Wallet::factory()->forUser($fundedInvestor)->withBalance(100_000)->create();
        $fundedEscrowId = $this->createEscrow($fundedEntrepreneur, $fundedDeal);
        $this->fund($fundedInvestor, $fundedEscrowId);

        $this->actingAs($fundedInvestor)
            ->postJson("/api/v1/escrows/{$fundedEscrowId}/cancel")
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $outsider = User::factory()->investor()->create();

        $this->actingAs($outsider)
            ->postJson("/api/v1/escrows/{$fundedEscrowId}/cancel")
            ->assertForbidden();
    }

    public function test_escrow_activity_history_and_list_visibility(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $this->fund($investor, $escrowId);
        $this->actingAs($entrepreneur)->postJson("/api/v1/escrows/{$escrowId}/request-release")->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'activity-release-key'])
            ->assertOk();

        $this->actingAs($entrepreneur)
            ->getJson("/api/v1/escrows/{$escrowId}/activity")
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.action', 'released')
            ->assertJsonPath('data.1.action', 'release_requested')
            ->assertJsonPath('data.2.action', 'funded')
            ->assertJsonPath('data.3.action', 'created');

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/escrows')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $escrowId);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/escrows?status=released')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/escrows?status=pending')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $outsider = User::factory()->investor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($outsider)->getJson("/api/v1/escrows/{$escrowId}/activity")->assertForbidden();
        $this->actingAs($admin)->getJson("/api/v1/escrows/{$escrowId}/activity")->assertForbidden();

        $this->actingAs($outsider)->getJson('/api/v1/escrows')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson('/api/v1/escrows')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_partial_escrow_uses_its_own_snapshot_amount_through_funding_and_release(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal(100_000);
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();

        $escrowId = (string) $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [
                'amount' => '400.00',
                'currency' => 'USD',
            ])
            ->assertCreated()
            ->assertJsonPath('data.amount', '400.00')
            ->assertJsonPath('data.deal.proposedAmount', '1000.00')
            ->assertJsonPath('data.isPartial', true)
            ->json('data.id');

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'partial-fund'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded')
            ->assertJsonPath('data.amount', '400.00');

        $funderWallet->refresh();
        $this->assertSame(60_000, $funderWallet->balance_minor);
        $this->assertSame(40_000, $funderWallet->reserved_minor);

        $reserveTransaction = WalletTransaction::query()
            ->where('type', WalletTransactionType::EscrowReserve->value)
            ->firstOrFail();
        $this->assertSame(40_000, $reserveTransaction->amount_minor);
        $this->assertLedgerBalanced($reserveTransaction, 'escrow:'.$reserveTransaction->deal_escrow_id);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'partial-release'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released')
            ->assertJsonPath('data.amount', '400.00');

        $funderWallet->refresh();
        $this->assertSame(60_000, $funderWallet->balance_minor);
        $this->assertSame(0, $funderWallet->reserved_minor);

        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->firstOrFail();
        $this->assertSame(40_000, $beneficiaryWallet->balance_minor);
        $this->assertSame(100_000, $deal->fresh()->proposed_amount_minor);
    }

    public function test_escrow_amount_and_currency_are_immutable_after_creation(): void
    {
        [$deal, $entrepreneur] = $this->acceptedDeal();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $escrow = DealEscrow::query()->where('public_id', $escrowId)->firstOrFail();

        try {
            $escrow->update(['amount_minor' => 50_000]);
            $this->fail('Escrow amounts should not be mutable after creation.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $escrow->fresh()->update(['currency' => 'EUR']);
            $this->fail('Escrow currency should not be mutable after creation.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $fresh = $escrow->fresh();
        $this->assertSame(100_000, $fresh->amount_minor);
        $this->assertSame('USD', $fresh->currency);

        // Status lifecycle updates remain allowed.
        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(100_000, $fresh->fresh()->amount_minor);
        $this->assertSame('USD', $fresh->fresh()->currency);
    }

    public function test_funding_is_rejected_when_the_escrow_snapshot_exceeds_the_current_deal_amount(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal(100_000);
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        // Simulate legacy/direct-database drift; API updates to locked terms are rejected.
        DB::table('deals')->where('id', $deal->id)->update(['proposed_amount_minor' => 50_000]);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'inconsistent-amount'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->assertEscrowUnfunded($wallet, $escrowId);
    }

    public function test_funding_is_rejected_when_the_escrow_currency_differs_from_the_deal_currency(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal(100_000);
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        DB::table('deals')->where('id', $deal->id)->update(['currency' => DealCurrency::EUR->value]);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'inconsistent-currency'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency');

        $this->assertEscrowUnfunded($wallet, $escrowId);
    }

    public function test_funding_is_rejected_when_the_deal_is_no_longer_accepted(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal(100_000);
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        DB::table('deals')->where('id', $deal->id)->update([
            'status' => DealStatus::Closed->value,
            'closed_at' => now(),
        ]);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'not-accepted-deal'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('deal');

        $this->assertEscrowUnfunded($wallet, $escrowId);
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

    private function createEscrow(User $actor, Deal $deal): string
    {
        return (string) $this->actingAs($actor)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertCreated()
            ->json('data.id');
    }

    private function fund(User $investor, string $escrowId): void
    {
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", [
                'idempotencyKey' => 'fund-'.$escrowId,
            ])
            ->assertOk();
    }

    private function assertEscrowUnfunded(Wallet $wallet, string $escrowId): void
    {
        $wallet->refresh();
        $this->assertSame(100_000, $wallet->balance_minor);
        $this->assertSame(0, $wallet->reserved_minor);
        $this->assertSame(
            EscrowStatus::Pending,
            DealEscrow::query()->where('public_id', $escrowId)->firstOrFail()->status,
        );
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseMissing('user_notifications', ['type' => 'escrow_funded']);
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
    }
}
