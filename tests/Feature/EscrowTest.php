<?php

namespace Tests\Feature;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\EscrowStatus;
use App\Enums\LedgerEntryDirection;
use App\Enums\WalletTransactionStatus;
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

    public function test_exact_idempotent_retries_return_the_original_success_without_duplicates(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        foreach ([1, 2] as $attempt) {
            $this->actingAs($investor)
                ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'exact-fund-key'])
                ->assertOk()
                ->assertJsonPath('data.id', $escrowId)
                ->assertJsonPath('data.status', 'funded');
        }

        $this->assertSame(0, $funderWallet->fresh()->balance_minor);
        $this->assertSame(100_000, $funderWallet->fresh()->reserved_minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_reserve')->count());
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertLedgerBalanced(
            WalletTransaction::query()->where('type', 'escrow_reserve')->firstOrFail(),
            'escrow:'.DealEscrow::query()->where('public_id', $escrowId)->firstOrFail()->id,
        );

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertOk();

        foreach ([1, 2] as $attempt) {
            $this->actingAs($investor)
                ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'exact-release-key'])
                ->assertOk()
                ->assertJsonPath('data.id', $escrowId)
                ->assertJsonPath('data.status', 'released');
        }

        $this->assertSame(0, $funderWallet->fresh()->balance_minor);
        $this->assertSame(0, $funderWallet->fresh()->reserved_minor);
        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->firstOrFail();
        $this->assertSame(100_000, $beneficiaryWallet->balance_minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_release')->count());
        $this->assertDatabaseCount('ledger_entries', 4);
        $this->assertLedgerBalanced(
            WalletTransaction::query()->where('type', 'escrow_release')->firstOrFail(),
            'escrow:'.DealEscrow::query()->where('public_id', $escrowId)->firstOrFail()->id,
        );
    }

    public function test_same_fund_key_cannot_be_reused_for_a_different_escrow(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $wallet = Wallet::factory()->forUser($investor)->withBalance(200_000)->create();
        $firstDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $secondDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $firstEscrowId = $this->createEscrow($entrepreneur, $firstDeal);
        $secondEscrowId = $this->createEscrow($entrepreneur, $secondDeal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/fund", ['idempotencyKey' => 'shared-fund-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded');

        $snapshot = $this->financialSnapshot($wallet);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$secondEscrowId}/fund", ['idempotencyKey' => 'shared-fund-key'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This idempotency key was already used for a different financial operation or escrow.');

        $this->assertSame($snapshot, $this->financialSnapshot($wallet));
        $this->assertSame(EscrowStatus::Funded, $this->escrowStatus($firstEscrowId));
        $this->assertSame(EscrowStatus::Pending, $this->escrowStatus($secondEscrowId));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_reserve')->count());
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertSame(1, $entrepreneur->userNotifications()->where('type', 'escrow_funded')->count());

        // Repeating the original escrow's request remains a safe no-op.
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/fund", ['idempotencyKey' => 'shared-fund-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded');

        $this->assertSame($snapshot, $this->financialSnapshot($wallet));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_reserve')->count());
        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_fund_key_reuse_with_a_different_amount_is_rejected(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal(100_000);
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();

        $escrowId = (string) $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [
                'amount' => '400.00',
                'currency' => 'USD',
            ])
            ->assertCreated()
            ->json('data.id');
        $escrow = DealEscrow::query()->where('public_id', $escrowId)->firstOrFail();

        WalletTransaction::query()->create([
            'wallet_id' => $wallet->id,
            'deal_id' => $deal->id,
            'deal_escrow_id' => $escrow->id,
            'type' => WalletTransactionType::EscrowReserve,
            'status' => WalletTransactionStatus::Completed,
            'amount_minor' => 50_000,
            'currency' => 'USD',
            'description' => 'Pre-existing mismatched reservation record',
            'idempotency_key' => 'amount-mismatch-key',
            'balance_after_minor' => 100_000,
            'reserved_after_minor' => 0,
        ]);

        $snapshot = $this->financialSnapshot($wallet);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'amount-mismatch-key'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This idempotency key was already used for a different financial operation or escrow.');

        $this->assertSame($snapshot, $this->financialSnapshot($wallet));
        $this->assertSame(EscrowStatus::Pending, $this->escrowStatus($escrowId));
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseMissing('user_notifications', ['type' => 'escrow_funded']);
    }

    public function test_escrow_idempotency_key_cannot_be_reused_for_a_different_operation(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $wallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'operation-key-0001'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded');

        $snapshot = $this->financialSnapshot($wallet);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/refund", ['idempotencyKey' => 'operation-key-0001'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This idempotency key was already used for a different financial operation or escrow.');

        $this->assertSame($snapshot, $this->financialSnapshot($wallet));
        $this->assertSame(EscrowStatus::Funded, $this->escrowStatus($escrowId));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_reserve')->count());
        $this->assertSame(0, WalletTransaction::query()->where('type', 'escrow_refund')->count());
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertDatabaseMissing('user_notifications', ['type' => 'escrow_refunded']);
    }

    public function test_release_key_cannot_be_reused_for_a_different_escrow(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(200_000)->create();
        $firstDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $secondDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $firstEscrowId = $this->createEscrow($entrepreneur, $firstDeal);
        $secondEscrowId = $this->createEscrow($entrepreneur, $secondDeal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/fund", ['idempotencyKey' => 'release-fund-a'])
            ->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$secondEscrowId}/fund", ['idempotencyKey' => 'release-fund-b'])
            ->assertOk();
        $this->actingAs($entrepreneur)->postJson("/api/v1/escrows/{$firstEscrowId}/request-release")->assertOk();
        $this->actingAs($entrepreneur)->postJson("/api/v1/escrows/{$secondEscrowId}/request-release")->assertOk();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/release", ['idempotencyKey' => 'shared-release-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->firstOrFail();
        $this->assertSame(100_000, $beneficiaryWallet->balance_minor);

        $funderSnapshot = $this->financialSnapshot($funderWallet);
        $beneficiarySnapshot = $this->financialSnapshot($beneficiaryWallet);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$secondEscrowId}/release", ['idempotencyKey' => 'shared-release-key'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This idempotency key was already used for a different financial operation or escrow.');

        $this->assertSame($funderSnapshot, $this->financialSnapshot($funderWallet));
        $this->assertSame($beneficiarySnapshot, $this->financialSnapshot($beneficiaryWallet));
        $this->assertSame(EscrowStatus::Released, $this->escrowStatus($firstEscrowId));
        $this->assertSame(EscrowStatus::ReleaseRequested, $this->escrowStatus($secondEscrowId));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_release')->count());
        $this->assertDatabaseCount('ledger_entries', 6);
        $this->assertSame(1, $entrepreneur->userNotifications()->where('type', 'escrow_released')->count());

        // Repeating the original release remains a safe no-op.
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/release", ['idempotencyKey' => 'shared-release-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $this->assertSame($funderSnapshot, $this->financialSnapshot($funderWallet));
        $this->assertSame($beneficiarySnapshot, $this->financialSnapshot($beneficiaryWallet));
    }

    public function test_refund_key_cannot_be_reused_for_a_different_escrow(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(200_000)->create();
        $firstDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $secondDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $firstEscrowId = $this->createEscrow($entrepreneur, $firstDeal);
        $secondEscrowId = $this->createEscrow($entrepreneur, $secondDeal);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/fund", ['idempotencyKey' => 'refund-fund-a'])
            ->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$secondEscrowId}/fund", ['idempotencyKey' => 'refund-fund-b'])
            ->assertOk();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/refund", ['idempotencyKey' => 'shared-refund-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $snapshot = $this->financialSnapshot($funderWallet);
        $this->assertSame(100_000, $funderWallet->fresh()->balance_minor);
        $this->assertSame(100_000, $funderWallet->fresh()->reserved_minor);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$secondEscrowId}/refund", ['idempotencyKey' => 'shared-refund-key'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This idempotency key was already used for a different financial operation or escrow.');

        $this->assertSame($snapshot, $this->financialSnapshot($funderWallet));
        $this->assertSame(EscrowStatus::Refunded, $this->escrowStatus($firstEscrowId));
        $this->assertSame(EscrowStatus::Funded, $this->escrowStatus($secondEscrowId));
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_refund')->count());
        $this->assertDatabaseCount('ledger_entries', 6);
        $this->assertSame(1, $entrepreneur->userNotifications()->where('type', 'escrow_refunded')->count());

        // Repeating the original refund remains a safe no-op.
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$firstEscrowId}/refund", ['idempotencyKey' => 'shared-refund-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->assertSame($snapshot, $this->financialSnapshot($funderWallet));
    }

    public function test_release_creates_a_missing_beneficiary_wallet_in_canonical_lock_order(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $deal = $this->acceptedDealFor($entrepreneur, $investor);
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $this->fund($investor, $escrowId);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertOk();

        $this->assertDatabaseMissing('wallets', ['user_id' => $entrepreneur->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'canonical-release-key'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertGreaterThan($investor->id, $entrepreneur->id);

        $this->assertSame(
            [$investor->id, $entrepreneur->id],
            array_slice($this->queryBindingSequence($log, 'from "users" where "users"."id" = ?'), 0, 2),
        );
        $this->assertSame(
            [$investor->id, $entrepreneur->id],
            array_slice($this->queryBindingSequence($log, 'from "wallets" where "user_id" = ?'), 0, 2),
        );

        $beneficiaryUserLockIndex = $this->firstQueryIndex(
            $log,
            'from "users" where "users"."id" = ?',
            $entrepreneur->id,
        );
        $walletInsertIndex = $this->firstQueryIndex($log, 'insert into "wallets"');

        $this->assertNotNull($beneficiaryUserLockIndex);
        $this->assertNotNull($walletInsertIndex);
        $this->assertLessThan($walletInsertIndex, $beneficiaryUserLockIndex);

        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->sole();
        $this->assertSame(100_000, $beneficiaryWallet->balance_minor);
        $this->assertSame(0, $beneficiaryWallet->reserved_minor);
        $this->assertSame(0, $funderWallet->fresh()->balance_minor);
        $this->assertSame(0, $funderWallet->fresh()->reserved_minor);

        $transaction = WalletTransaction::query()
            ->where('type', WalletTransactionType::EscrowRelease->value)
            ->firstOrFail();
        $this->assertLedgerBalanced($transaction, 'escrow:'.$transaction->deal_escrow_id);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'escrow_release')->count());
        $this->assertDatabaseCount('ledger_entries', 4);
    }

    public function test_failed_release_does_not_create_a_beneficiary_wallet(): void
    {
        [$deal, $entrepreneur, $investor] = $this->acceptedDeal();
        $funderWallet = Wallet::factory()->forUser($investor)->withBalance(100_000)->create();
        $escrowId = $this->createEscrow($entrepreneur, $deal);
        $this->fund($investor, $escrowId);

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/release", ['idempotencyKey' => 'failed-release-key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseMissing('wallets', ['user_id' => $entrepreneur->id]);
        $this->assertSame(0, $funderWallet->fresh()->balance_minor);
        $this->assertSame(100_000, $funderWallet->fresh()->reserved_minor);
        $this->assertSame(1, WalletTransaction::query()->count());
        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_duplicate_escrow_creation_returns_a_clean_conflict_without_financial_side_effects(): void
    {
        [$deal, $entrepreneur] = $this->acceptedDeal();
        $escrowId = $this->createEscrow($entrepreneur, $deal);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['deal' => 'This deal already has an escrow record.']);

        $this->assertSame(1, DealEscrow::query()->count());
        $this->assertSame($escrowId, DealEscrow::query()->firstOrFail()->public_id);
        $this->assertDatabaseCount('escrow_activities', 1);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('user_notifications', 0);
    }

    public function test_database_unique_violation_for_deal_id_is_translated_to_a_clean_conflict(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite trigger simulation is used to force the competing insert.');
        }

        [$deal, $entrepreneur] = $this->acceptedDeal();

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER escrow_creation_race
            BEFORE INSERT ON deal_escrows
            BEGIN
                INSERT INTO deal_escrows (
                    public_id, deal_id, initiated_by_id, funder_id, beneficiary_id,
                    amount_minor, currency, status, created_at, updated_at
                ) VALUES (
                    '01J00000000000000000000000', NEW.deal_id, NEW.initiated_by_id, NEW.funder_id,
                    NEW.beneficiary_id, NEW.amount_minor, NEW.currency, NEW.status, NEW.created_at, NEW.updated_at
                );
            END
        SQL);

        try {
            $this->actingAs($entrepreneur)
                ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['deal' => 'This deal already has an escrow record.']);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS escrow_creation_race');
        }

        $this->assertDatabaseCount('deal_escrows', 0);
        $this->assertDatabaseCount('escrow_activities', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('user_notifications', 0);
    }

    public function test_unrelated_database_integrity_violations_are_not_translated_to_duplicate_deal_errors(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite trigger simulation is used to force the integrity errors.');
        }

        // A unique violation on a different column of the same table must surface as a server error.
        [$firstDeal, $firstEntrepreneur] = $this->acceptedDeal();
        [$secondDeal, $secondEntrepreneur] = $this->acceptedDeal();
        $this->actingAs($firstEntrepreneur)
            ->postJson("/api/v1/deals/{$firstDeal->public_id}/escrow", [])
            ->assertCreated();

        DB::unprepared(<<<SQL
            CREATE TRIGGER escrow_public_id_conflict
            BEFORE INSERT ON deal_escrows
            WHEN NEW.deal_id = {$secondDeal->id}
            BEGIN
                SELECT RAISE(ABORT, 'UNIQUE constraint failed: deal_escrows.public_id');
            END
        SQL);

        try {
            $this->actingAs($secondEntrepreneur)
                ->postJson("/api/v1/deals/{$secondDeal->public_id}/escrow", [])
                ->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS escrow_public_id_conflict');
        }

        $this->assertSame(1, DealEscrow::query()->count());
        $this->assertSame(0, DealEscrow::query()->where('deal_id', $secondDeal->id)->count());

        // A non-unique integrity failure must not be caught by the duplicate handler either.
        [$thirdDeal, $thirdEntrepreneur] = $this->acceptedDeal();

        DB::unprepared(<<<SQL
            CREATE TRIGGER escrow_fk_conflict
            BEFORE INSERT ON deal_escrows
            WHEN NEW.deal_id = {$thirdDeal->id}
            BEGIN
                SELECT RAISE(ABORT, 'FOREIGN KEY constraint failed');
            END
        SQL);

        try {
            $this->actingAs($thirdEntrepreneur)
                ->postJson("/api/v1/deals/{$thirdDeal->public_id}/escrow", [])
                ->assertStatus(500);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS escrow_fk_conflict');
        }

        $this->assertSame(1, DealEscrow::query()->count());
        $this->assertSame(0, DealEscrow::query()->where('deal_id', $thirdDeal->id)->count());
        $this->assertDatabaseCount('escrow_activities', 1);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertDatabaseCount('user_notifications', 0);
    }

    /**
     * @return array{0: Deal, 1: User, 2: User}
     */
    private function acceptedDeal(int $amountMinor = 100_000): array
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        return [$this->acceptedDealFor($entrepreneur, $investor, $amountMinor), $entrepreneur, $investor];
    }

    private function acceptedDealFor(User $entrepreneur, User $investor, int $amountMinor = 100_000): Deal
    {
        return Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'proposed_amount_minor' => $amountMinor,
            'currency' => DealCurrency::USD,
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
        ]);
    }

    private function escrowStatus(string $escrowId): EscrowStatus
    {
        return DealEscrow::query()->where('public_id', $escrowId)->firstOrFail()->status;
    }

    /**
     * @return array<string, int>
     */
    private function financialSnapshot(Wallet $wallet): array
    {
        $wallet->refresh();

        return [
            'balance_minor' => $wallet->balance_minor,
            'reserved_minor' => $wallet->reserved_minor,
            'wallet_transactions' => WalletTransaction::query()->count(),
            'ledger_entries' => LedgerEntry::query()->count(),
        ];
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
    }
}
