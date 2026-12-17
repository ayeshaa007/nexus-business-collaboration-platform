<?php

namespace Tests\Feature;

use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\WalletCurrency;
use App\Models\Deal;
use App\Models\User;
use App\Services\EscrowService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinanceReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconcile_command_passes_for_consistent_wallet_escrow_and_ledger_records(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $wallets = app(WalletService::class);
        $wallets->walletFor($investor, WalletCurrency::USD);
        $wallets->deposit($investor, WalletCurrency::USD, 300_000, 'clean-deposit-key');

        $releasedDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $releasedEscrow = app(EscrowService::class)->create($entrepreneur, $releasedDeal, []);
        $escrows = app(EscrowService::class);
        $escrows->fund($releasedEscrow, $investor, 'clean-release-fund-key');
        $escrows->requestRelease($releasedEscrow->fresh(), $entrepreneur);
        $escrows->release($releasedEscrow->fresh(), $investor, 'clean-release-key');

        $activeDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $activeEscrow = $escrows->create($entrepreneur, $activeDeal, []);
        $escrows->fund($activeEscrow, $investor, 'clean-active-fund-key');

        $this->artisan('finance:reconcile')
            ->expectsOutput('Financial records are consistent.')
            ->assertExitCode(0);
    }

    public function test_reconcile_command_detects_wallet_balance_and_reserved_drift(): void
    {
        $user = User::factory()->entrepreneur()->create();
        $wallet = app(WalletService::class)->walletFor($user, WalletCurrency::USD);
        app(WalletService::class)->deposit($user, WalletCurrency::USD, 10_000, 'drift-deposit-key');

        DB::table('wallets')->where('id', $wallet->id)->update([
            'balance_minor' => 9_999,
            'reserved_minor' => 1,
        ]);

        $this->artisan('finance:reconcile')
            ->expectsOutputToContain("Wallet {$wallet->public_id} balance_minor is 9999")
            ->expectsOutputToContain("Wallet {$wallet->public_id} reserved_minor is 1")
            ->assertExitCode(1);
    }

    public function test_reconcile_command_detects_transaction_snapshot_drift_and_missing_ledger_entries(): void
    {
        $user = User::factory()->entrepreneur()->create();
        $wallet = app(WalletService::class)->walletFor($user, WalletCurrency::USD);
        app(WalletService::class)->deposit($user, WalletCurrency::USD, 10_000, 'missing-ledger-deposit-key');

        $publicId = (string) Str::ulid();
        DB::table('wallet_transactions')->insert([
            'public_id' => $publicId,
            'wallet_id' => $wallet->id,
            'deal_id' => null,
            'deal_escrow_id' => null,
            'type' => 'deposit',
            'status' => 'completed',
            'amount_minor' => 500,
            'currency' => 'USD',
            'description' => 'Inserted without ledger entries',
            'idempotency_key' => 'manually-inserted-deposit-key',
            'balance_after_minor' => 10_400,
            'reserved_after_minor' => 0,
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('finance:reconcile')
            ->expectsOutputToContain("Transaction {$publicId} has balance_after_minor 10400; expected 10500.")
            ->expectsOutputToContain("Transaction {$publicId} has no ledger entries.")
            ->assertExitCode(1);
    }

    public function test_reconcile_command_detects_unbalanced_ledger_entries(): void
    {
        $user = User::factory()->entrepreneur()->create();
        $wallet = app(WalletService::class)->walletFor($user, WalletCurrency::USD);
        $transaction = app(WalletService::class)->deposit(
            $user,
            WalletCurrency::USD,
            2_500,
            'unbalanced-ledger-key',
        );

        DB::table('ledger_entries')->insert([
            'public_id' => (string) Str::ulid(),
            'wallet_transaction_id' => $transaction->id,
            'account_type' => 'system',
            'account_key' => 'system:deposits',
            'direction' => 'debit',
            'amount_minor' => 2_500,
            'currency' => 'USD',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('finance:reconcile')
            ->expectsOutputToContain("Transaction {$transaction->public_id} ledger entries are unbalanced")
            ->expectsOutputToContain("Transaction {$transaction->public_id} has 3 ledger entries; expected 2.")
            ->expectsOutputToContain('Global ledger is unbalanced')
            ->assertExitCode(1);
    }

    public function test_reconcile_command_detects_escrow_lifecycle_and_deal_term_inconsistencies(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $wallet = app(WalletService::class)->walletFor($investor, WalletCurrency::USD);
        app(WalletService::class)->deposit($investor, WalletCurrency::USD, 100_000, 'escrow-drift-deposit-key');

        $deal = $this->acceptedDealFor($entrepreneur, $investor);
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        app(EscrowService::class)->fund($escrow, $investor, 'escrow-drift-fund-key');

        // Simulate direct database drift that the API and Eloquent guards prevent.
        DB::table('deals')->where('id', $deal->id)->update(['proposed_amount_minor' => 50_000]);
        DB::table('deal_escrows')->where('id', $escrow->id)->update(['status' => 'released']);

        $this->artisan('finance:reconcile')
            ->expectsOutputToContain("Escrow {$escrow->public_id} amount 100000 exceeds deal")
            ->expectsOutputToContain("Escrow {$escrow->public_id} with status released has transaction counts")
            ->expectsOutputToContain("Wallet {$wallet->public_id} reserved_minor is 100000; active escrows require 0.")
            ->assertExitCode(1);
    }

    public function test_reconcile_command_detects_escrow_reference_and_role_mismatches(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $other = User::factory()->investor()->create();
        $wallet = app(WalletService::class)->walletFor($investor, WalletCurrency::USD);
        app(WalletService::class)->deposit($investor, WalletCurrency::USD, 100_000, 'role-drift-deposit-key');

        $deal = $this->acceptedDealFor($entrepreneur, $investor);
        $escrow = app(EscrowService::class)->create($entrepreneur, $deal, []);
        app(EscrowService::class)->fund($escrow, $investor, 'role-drift-fund-key');

        // Insert a malformed reservation transaction against a non-escrow wallet.
        $otherWallet = app(WalletService::class)->walletFor($other, WalletCurrency::USD);
        $publicId = (string) Str::ulid();
        DB::table('wallet_transactions')->insert([
            'public_id' => $publicId,
            'wallet_id' => $otherWallet->id,
            'deal_id' => $deal->id,
            'deal_escrow_id' => $escrow->id,
            'type' => 'escrow_reserve',
            'status' => 'completed',
            'amount_minor' => 1_000,
            'currency' => 'USD',
            'description' => 'Wrong participant reservation',
            'idempotency_key' => 'wrong-participant-key',
            'balance_after_minor' => 0,
            'reserved_after_minor' => 1_000,
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert a second escrow whose funder does not match the deal investor.
        $secondDeal = $this->acceptedDealFor($entrepreneur, $investor);
        $secondPublicId = (string) Str::ulid();
        DB::table('deal_escrows')->insert([
            'public_id' => $secondPublicId,
            'deal_id' => $secondDeal->id,
            'initiated_by_id' => $entrepreneur->id,
            'funder_id' => $other->id,
            'beneficiary_id' => $entrepreneur->id,
            'amount_minor' => 10_000,
            'currency' => 'USD',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('finance:reconcile')
            ->expectsOutputToContain("Transaction {$publicId} is recorded on wallet {$otherWallet->public_id} for the wrong escrow participant.")
            ->expectsOutputToContain("Escrow {$secondPublicId} funder {$other->id} does not match deal {$secondDeal->public_id} investor {$investor->id}.")
            ->expectsOutputToContain("Escrow {$escrow->public_id} with status funded has transaction counts")
            ->assertExitCode(1);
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
}
