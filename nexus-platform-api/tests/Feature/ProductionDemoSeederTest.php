<?php

namespace Tests\Feature;

use App\Enums\CollaborationRequestStatus;
use App\Enums\DealStatus;
use App\Enums\EscrowStatus;
use App\Enums\MeetingStatus;
use App\Models\CollaborationRequest;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\Document;
use App\Models\Meeting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\FinanceReconciliationService;
use Database\Seeders\ProductionDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductionDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_production_demo_seeder_is_idempotent_and_preserves_existing_users_and_data(): void
    {
        $genuine = User::factory()->entrepreneur()->create([
            'public_id' => 'genuine-user-000001',
            'name' => 'Existing Founder',
            'email' => 'existing.founder@example.org',
            'password' => 'existing-secret-123',
            'bio' => 'Genuine production profile that must not be touched.',
        ]);

        $genuineBefore = $genuine->fresh()->getAttributes();
        $genuineProfileBefore = $genuine->entrepreneurProfile()->firstOrFail()->getAttributes();

        $tables = [
            'users',
            'entrepreneur_profiles',
            'investor_profiles',
            'collaboration_requests',
            'user_notifications',
            'conversations',
            'conversation_participants',
            'messages',
            'documents',
            'document_shares',
            'document_activity_logs',
            'deals',
            'deal_activities',
            'deal_documents',
            'meetings',
            'meeting_participants',
            'meeting_activities',
            'wallets',
            'wallet_transactions',
            'ledger_entries',
            'deal_escrows',
            'escrow_activities',
        ];

        $this->seed(ProductionDemoSeeder::class);

        $firstCounts = collect($tables)->mapWithKeys(
            static fn (string $table): array => [$table => DB::table($table)->count()]
        )->all();

        $this->assertSame($genuineBefore, $genuine->fresh()->getAttributes());
        $this->assertSame(
            $genuineProfileBefore,
            $genuine->entrepreneurProfile()->firstOrFail()->getAttributes(),
        );

        $this->seed(ProductionDemoSeeder::class);

        $secondCounts = collect($tables)->mapWithKeys(
            static fn (string $table): array => [$table => DB::table($table)->count()]
        )->all();

        $this->assertSame($firstCounts, $secondCounts);
        $this->assertSame($genuineBefore, $genuine->fresh()->getAttributes());
        $this->assertSame(
            $genuineProfileBefore,
            $genuine->entrepreneurProfile()->firstOrFail()->getAttributes(),
        );

        $this->assertSame(8, $secondCounts['users']);
        $this->assertSame(8, $secondCounts['collaboration_requests']);
        $this->assertSame(7, $secondCounts['documents']);
        $this->assertSame(9, $secondCounts['deals']);
        $this->assertSame(4, $secondCounts['deal_escrows']);
        $this->assertSame(6, $secondCounts['meetings']);
        $this->assertSame(4, $secondCounts['conversations']);
        $this->assertSame(11, $secondCounts['messages']);
        $this->assertSame(4, $secondCounts['wallets']);
        $this->assertSame(7, $secondCounts['wallet_transactions']);
        $this->assertSame(14, $secondCounts['ledger_entries']);

        $demoUsers = User::query()
            ->where('email', 'like', '%@'.ProductionDemoSeeder::DEMO_EMAIL_DOMAIN)
            ->orderBy('public_id')
            ->get();

        $this->assertCount(7, $demoUsers);
        $this->assertSame(4, $demoUsers->filter(fn (User $user): bool => $user->role->value === 'entrepreneur')->count());
        $this->assertSame(3, $demoUsers->filter(fn (User $user): bool => $user->role->value === 'investor')->count());

        foreach ($demoUsers as $demoUser) {
            $this->assertNotNull($demoUser->email_verified_at);
            $this->assertStringStartsWith('demo-', (string) $demoUser->public_id);
            $this->assertFalse(Hash::check('password123', $demoUser->password));
            $this->assertNotSame('', $demoUser->password);
        }

        $this->assertSame(3, CollaborationRequest::query()->where('status', CollaborationRequestStatus::Pending)->count());
        $this->assertSame(3, CollaborationRequest::query()->where('status', CollaborationRequestStatus::Accepted)->count());
        $this->assertSame(1, CollaborationRequest::query()->where('status', CollaborationRequestStatus::Declined)->count());
        $this->assertSame(1, CollaborationRequest::query()->where('status', CollaborationRequestStatus::Cancelled)->count());

        foreach (CollaborationRequest::query()->get() as $request) {
            if ($request->status === CollaborationRequestStatus::Pending) {
                $this->assertNotNull($request->active_pending_key);
                $this->assertSame(
                    CollaborationRequest::pendingKeyFor($request->sender_id, $request->recipient_id),
                    $request->active_pending_key,
                );
            } else {
                $this->assertNull($request->active_pending_key);
            }
        }

        $expectedDealStatuses = [
            DealStatus::Proposed->value => 1,
            DealStatus::UnderDiscussion->value => 1,
            DealStatus::DueDiligence->value => 1,
            DealStatus::Negotiation->value => 1,
            DealStatus::Accepted->value => 3,
            DealStatus::Rejected->value => 1,
            DealStatus::Closed->value => 1,
        ];

        foreach ($expectedDealStatuses as $status => $expectedCount) {
            $this->assertSame($expectedCount, Deal::query()->where('status', $status)->count(), $status);
        }

        $expectedEscrowStatuses = [
            EscrowStatus::Pending->value => 1,
            EscrowStatus::Funded->value => 1,
            EscrowStatus::ReleaseRequested->value => 1,
            EscrowStatus::Released->value => 1,
        ];

        foreach ($expectedEscrowStatuses as $status => $expectedCount) {
            $this->assertSame($expectedCount, DealEscrow::query()->where('status', $status)->count(), $status);
        }

        $this->assertSame(2, Meeting::query()->where('status', MeetingStatus::Completed)->count());
        $this->assertSame(1, Meeting::query()->where('status', MeetingStatus::Cancelled)->count());
        $this->assertSame(3, Meeting::query()->where('status', MeetingStatus::Scheduled)->count());
        $this->assertSame(0, Meeting::query()->where('status', MeetingStatus::Scheduled)->where('starts_at', '<', now())->count());

        $inv1 = User::query()->where('public_id', 'demo-inv-0001')->firstOrFail();
        $inv1Wallet = Wallet::query()->where('user_id', $inv1->id)->where('currency', 'USD')->firstOrFail();
        $this->assertSame(127_000_000, $inv1Wallet->balance_minor);
        $this->assertSame(78_000_000, $inv1Wallet->reserved_minor);

        $inv2 = User::query()->where('public_id', 'demo-inv-0002')->firstOrFail();
        $inv2Wallet = Wallet::query()->where('user_id', $inv2->id)->where('currency', 'EUR')->firstOrFail();
        $this->assertSame(150_000_000, $inv2Wallet->balance_minor);
        $this->assertSame(0, $inv2Wallet->reserved_minor);

        $inv3 = User::query()->where('public_id', 'demo-inv-0003')->firstOrFail();
        $inv3Wallet = Wallet::query()->where('user_id', $inv3->id)->where('currency', 'GBP')->firstOrFail();
        $this->assertSame(46_000_000, $inv3Wallet->balance_minor);
        $this->assertSame(54_000_000, $inv3Wallet->reserved_minor);

        $ent1 = User::query()->where('public_id', 'demo-ent-0001')->firstOrFail();
        $ent1Wallet = Wallet::query()->where('user_id', $ent1->id)->where('currency', 'USD')->firstOrFail();
        $this->assertSame(95_000_000, $ent1Wallet->balance_minor);
        $this->assertSame(0, $ent1Wallet->reserved_minor);

        $this->assertSame(0, WalletTransaction::query()->where('status', '!=', 'completed')->count());
        $this->assertSame([], app(FinanceReconciliationService::class)->issues());

        $documents = Document::query()->orderBy('public_id')->get();
        $this->assertCount(7, $documents);

        foreach ($documents as $document) {
            $this->assertStringStartsWith('[Demo]', (string) $document->description);
            Storage::disk('local')->assertExists($document->stored_path);
            $this->assertSame($document->size, Storage::disk('local')->size($document->stored_path));
            $this->assertGreaterThan(0, $document->shares()->count());
        }

        $fundedDeal = Deal::query()->where('title', '[Demo] Northstar Ledger working capital facility')->firstOrFail();
        $fundedEscrow = DealEscrow::query()->where('deal_id', $fundedDeal->id)->firstOrFail();
        $this->assertSame(EscrowStatus::Funded, $fundedEscrow->status);
        $this->assertSame(78_000_000, $fundedEscrow->amount_minor);

        $releaseDeal = Deal::query()->where('title', '[Demo] Kumo Robotics pilot deployment escrow')->firstOrFail();
        $releaseEscrow = DealEscrow::query()->where('deal_id', $releaseDeal->id)->firstOrFail();
        $this->assertSame(EscrowStatus::ReleaseRequested, $releaseEscrow->status);
        $this->assertNotNull($releaseEscrow->release_requested_at);

        Sanctum::actingAs($ent1);

        $this->getJson('/api/v1/deals')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/v1/collaboration-requests')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/meetings')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'existing.founder@example.org',
            'password' => 'existing-secret-123',
            'role' => 'entrepreneur',
        ])->assertOk()->assertJsonPath('data.tokenType', 'Bearer');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Genuine User',
            'email' => 'new.genuine.user@example.org',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'investor',
        ])->assertCreated()->assertJsonPath('data.tokenType', 'Bearer');

        $this->assertDatabaseHas('users', [
            'email' => 'new.genuine.user@example.org',
            'role' => 'investor',
        ]);
    }
}
