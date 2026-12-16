<?php

namespace Tests\Feature;

use App\Enums\DealActivityAction;
use App\Enums\DealStatus;
use App\Enums\EscrowStatus;
use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\DealEscrow;
use App\Models\User;
use App\Models\Wallet;
use App\Services\DealNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DealTest extends TestCase
{
    use RefreshDatabase;

    public function test_deal_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/deals')->assertUnauthorized();
        $this->postJson('/api/v1/deals', [])->assertUnauthorized();
        $this->getJson('/api/v1/deals/anything')->assertUnauthorized();
        $this->patchJson('/api/v1/deals/anything', [])->assertUnauthorized();
        $this->patchJson('/api/v1/deals/anything/status', [])->assertUnauthorized();
        $this->getJson('/api/v1/deals/anything/activity')->assertUnauthorized();
        $this->getJson('/api/v1/deals/anything/documents')->assertUnauthorized();
    }

    public function test_entrepreneur_can_create_a_deal_with_an_investor(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $response = $this->actingAs($entrepreneur)
            ->postJson('/api/v1/deals', $this->payload($investor, [
                'title' => 'Series A expansion',
                'proposedAmount' => '1500000.00',
                'currency' => 'USD',
            ]));

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', DealStatus::Proposed->value)
            ->assertJsonPath('data.proposedAmount', '1500000.00')
            ->assertJsonPath('data.proposedAmountMinor', 150_000_000)
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.entrepreneur.id', $entrepreneur->public_id)
            ->assertJsonPath('data.investor.id', $investor->public_id)
            ->assertJsonPath('data.initiatedBy.id', $entrepreneur->public_id)
            ->assertJsonPath('data.counterpart.id', $investor->public_id)
            ->assertJsonPath('data.viewerRole', 'entrepreneur')
            ->assertJsonPath('data.isInitiator', true);

        $deal = Deal::query()->firstOrFail();

        $this->assertSame($entrepreneur->id, $deal->entrepreneur_id);
        $this->assertSame($investor->id, $deal->investor_id);
        $this->assertSame($entrepreneur->id, $deal->initiated_by_id);
        $this->assertSame(150_000_000, $deal->proposed_amount_minor);

        $this->assertDatabaseHas('deal_activities', [
            'deal_id' => $deal->id,
            'actor_id' => $entrepreneur->id,
            'action' => DealActivityAction::Created->value,
        ]);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'actor_id' => $entrepreneur->id,
            'type' => 'deal_proposed',
        ]);

        $this->assertDatabaseMissing('user_notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'deal_proposed',
        ]);
    }

    public function test_investor_can_create_a_deal_with_an_entrepreneur(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $response = $this->actingAs($investor)
            ->postJson('/api/v1/deals', $this->payload($entrepreneur));

        $response->assertCreated()
            ->assertJsonPath('data.entrepreneur.id', $entrepreneur->public_id)
            ->assertJsonPath('data.investor.id', $investor->public_id)
            ->assertJsonPath('data.initiatedBy.id', $investor->public_id)
            ->assertJsonPath('data.viewerRole', 'investor');
    }

    public function test_counterpart_must_have_the_opposite_role(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $otherEntrepreneur = User::factory()->entrepreneur()->create();

        $this->actingAs($entrepreneur)
            ->postJson('/api/v1/deals', $this->payload($otherEntrepreneur))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('counterpartId');

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_a_user_cannot_create_a_self_deal(): void
    {
        $investor = User::factory()->investor()->create();

        $this->actingAs($investor)
            ->postJson('/api/v1/deals', $this->payload($investor))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('counterpartId');

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_admins_cannot_create_or_access_deals(): void
    {
        $admin = User::factory()->admin()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->actingAs($admin)
            ->postJson('/api/v1/deals', $this->payload($investor))
            ->assertForbidden();

        $deal = $this->makeDeal($entrepreneur, $investor);

        $this->actingAs($admin)->getJson("/api/v1/deals/{$deal->public_id}")->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/deals')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_deal_payloads_are_rejected(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $cases = [
            ['title' => ''],
            ['proposedAmount' => '0'],
            ['proposedAmount' => '-100.00'],
            ['proposedAmount' => '100.999'],
            ['proposedAmount' => 'not-money'],
            ['currency' => 'JPY'],
            ['counterpartId' => 'missing-ulid'],
            ['expectedCloseDate' => now()->subDay()->toDateString()],
        ];

        foreach ($cases as $override) {
            $this->actingAs($entrepreneur)
                ->postJson('/api/v1/deals', $this->payload($investor, $override))
                ->assertUnprocessable();
        }

        $this->assertDatabaseCount('deals', 0);
    }

    public function test_only_deal_participants_can_view_or_act_on_a_deal(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $outsider = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor);

        $this->actingAs($outsider)
            ->getJson("/api/v1/deals/{$deal->public_id}")
            ->assertForbidden();
        $this->actingAs($outsider)
            ->patchJson("/api/v1/deals/{$deal->public_id}", ['title' => 'Hijacked'])
            ->assertForbidden();
        $this->actingAs($outsider)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'negotiation'])
            ->assertForbidden();
        $this->actingAs($outsider)
            ->getJson("/api/v1/deals/{$deal->public_id}/activity")
            ->assertForbidden();
        $this->actingAs($outsider)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertForbidden();

        $this->assertSame(DealStatus::Proposed, $deal->fresh()->status);
    }

    public function test_index_only_returns_the_viewers_deals_and_supports_filters(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create(['name' => 'Sarah Johnson']);
        $investor = User::factory()->investor()->create(['name' => 'Michael Rodriguez']);
        $otherInvestor = User::factory()->investor()->create(['name' => 'Jennifer Lee']);
        $otherEntrepreneur = User::factory()->entrepreneur()->create(['name' => 'David Chen']);

        $solar = $this->makeDeal($entrepreneur, $investor, [
            'title' => 'Solar expansion',
            'status' => DealStatus::Proposed,
            'created_at' => now()->subDays(5),
        ]);
        $wind = $this->makeDeal($entrepreneur, $otherInvestor, [
            'title' => 'Wind farm pilot',
            'status' => DealStatus::UnderDiscussion,
        ]);
        $this->makeDeal($otherEntrepreneur, $investor, [
            'title' => 'Health records platform',
            'status' => DealStatus::Negotiation,
        ]);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 2);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?status=proposed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $solar->public_id);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?search=Wind')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wind->public_id);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?search=Jennifer')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wind->public_id);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?status=bogus')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?from='.now()->subDays(2)->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wind->public_id);
    }

    public function test_index_filters_by_the_viewers_role_and_paginates(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        foreach (range(1, 3) as $index) {
            $this->makeDeal($entrepreneur, $investor, ['title' => "Deal {$index}"]);
        }

        $this->makeDeal($investor, User::factory()->entrepreneur()->create(), ['title' => 'Investor initiated']);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?role=entrepreneur&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.pagination.lastPage', 2);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/deals?role=investor')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_participant_can_update_deal_details_and_changes_are_recorded(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'title' => 'Original title',
            'proposed_amount_minor' => 100_000_00,
            'currency' => 'USD',
        ]);

        $response = $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}", [
                'title' => 'Updated title',
                'proposedAmount' => '250000.00',
                'currency' => 'EUR',
                'expectedCloseDate' => now()->addMonths(2)->toDateString(),
                'description' => 'Revised terms.',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.title', 'Updated title')
            ->assertJsonPath('data.proposedAmount', '250000.00')
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.description', 'Revised terms.');

        $deal->refresh();
        $this->assertSame(250_000_00, $deal->proposed_amount_minor);

        $activity = DealActivity::query()
            ->where('deal_id', $deal->id)
            ->where('action', DealActivityAction::DetailsUpdated->value)
            ->firstOrFail();

        $this->assertSame($investor->id, $activity->actor_id);
        $this->assertSame('Original title', $activity->old_values['title']);
        $this->assertSame('Updated title', $activity->new_values['title']);
        $this->assertSame('USD', $activity->old_values['currency']);
        $this->assertSame('EUR', $activity->new_values['currency']);
    }

    public function test_valid_status_transitions_update_timestamps_and_activity(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'due_diligence'])
            ->assertOk()
            ->assertJsonPath('data.status', 'due_diligence');

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertNotNull($deal->fresh()->accepted_at);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->assertNotNull($deal->fresh()->closed_at);

        $actions = DealActivity::query()
            ->where('deal_id', $deal->id)
            ->orderBy('id')
            ->pluck('action')
            ->map(fn ($action) => $action->value)
            ->all();

        $this->assertSame([
            DealActivityAction::Created->value,
            DealActivityAction::StatusChanged->value,
            DealActivityAction::Accepted->value,
            DealActivityAction::Closed->value,
        ], $actions);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'type' => 'deal_status_updated',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'type' => 'deal_accepted',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'type' => 'deal_closed',
        ]);
    }

    public function test_invalid_and_terminal_status_transitions_are_rejected(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $deal = $this->makeDeal($entrepreneur, $investor);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'closed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame(DealStatus::Proposed, $deal->fresh()->status);

        $deal->forceFill(['status' => DealStatus::Accepted])->save();

        // Accepted deals may only close; they cannot be rejected afterwards.
        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'rejected'])
            ->assertUnprocessable();

        $rejected = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Rejected,
            'rejected_at' => now(),
        ]);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$rejected->public_id}/status", ['status' => 'negotiation'])
            ->assertForbidden();

        $closed = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Closed,
            'closed_at' => now(),
        ]);

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$closed->public_id}/status", ['status' => 'accepted'])
            ->assertForbidden();
    }

    public function test_terminal_deals_cannot_be_edited(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Closed,
            'closed_at' => now(),
        ]);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}", ['title' => 'Changed'])
            ->assertForbidden();
    }

    public function test_activity_is_paginated_and_ordered_newest_first(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor);

        foreach (['under_discussion', 'due_diligence', 'negotiation'] as $status) {
            $this->actingAs($entrepreneur)
                ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => $status])
                ->assertOk();
        }

        $response = $this->actingAs($investor)
            ->getJson("/api/v1/deals/{$deal->public_id}/activity?per_page=2")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 4);

        $this->assertSame('negotiation', $response->json('data.0.newValues.status'));
    }

    public function test_deal_creation_rolls_back_when_notification_delivery_fails(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->app->instance(DealNotificationService::class, new class extends DealNotificationService
        {
            public function proposed(Deal $deal, User $actor): void
            {
                throw new RuntimeException('notification failed');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($entrepreneur)
                ->postJson('/api/v1/deals', $this->payload($investor));
            $this->fail('Expected the notification failure to abort the transaction.');
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseCount('deals', 0);
        $this->assertDatabaseCount('deal_activities', 0);
    }

    public function test_notifications_are_deduplicated_on_retries(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor);

        $service = app(DealNotificationService::class);

        $service->proposed($deal, $entrepreneur);
        $service->proposed($deal, $entrepreneur);
        $service->proposed($deal, $entrepreneur);

        $this->assertSame(
            1,
            DB::table('user_notifications')
                ->where('user_id', $investor->id)
                ->where('type', 'deal_proposed')
                ->count(),
        );
    }

    public function test_an_accepted_deal_cannot_change_its_proposed_amount(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
            'proposed_amount_minor' => 100_000,
            'currency' => 'USD',
        ]);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}", ['proposedAmount' => '2000.00'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proposedAmount');

        $deal->refresh();
        $this->assertSame(100_000, $deal->proposed_amount_minor);
        $this->assertDatabaseMissing('deal_activities', [
            'deal_id' => $deal->id,
            'action' => DealActivityAction::DetailsUpdated->value,
        ]);

        $this->actingAs($entrepreneur)
            ->getJson("/api/v1/deals/{$deal->public_id}")
            ->assertOk()
            ->assertJsonPath('data.financialTermsLocked', true);
    }

    public function test_an_accepted_deal_cannot_change_its_currency(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
            'proposed_amount_minor' => 100_000,
            'currency' => 'USD',
        ]);

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}", ['currency' => 'EUR'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency');

        $deal->refresh();
        $this->assertSame('USD', $deal->currency->value);
        $this->assertDatabaseMissing('deal_activities', [
            'deal_id' => $deal->id,
            'action' => DealActivityAction::DetailsUpdated->value,
        ]);
    }

    public function test_financial_terms_are_locked_when_an_escrow_exists_regardless_of_deal_status(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Proposed,
            'proposed_amount_minor' => 100_000,
            'currency' => 'USD',
        ]);
        $escrow = DealEscrow::factory()->create([
            'deal_id' => $deal->id,
            'amount_minor' => 100_000,
            'currency' => 'USD',
        ]);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}", [
                'proposedAmount' => '250000.00',
                'currency' => 'EUR',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['proposedAmount', 'currency']);

        $deal->refresh();
        $escrow->refresh();
        $this->assertSame(100_000, $deal->proposed_amount_minor);
        $this->assertSame('USD', $deal->currency->value);
        $this->assertSame(100_000, $escrow->amount_minor);
        $this->assertSame('USD', $escrow->currency);

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}", ['title' => 'Renamed while escrow exists'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed while escrow exists')
            ->assertJsonPath('data.financialTermsLocked', true);
    }

    public function test_non_financial_updates_remain_possible_after_acceptance(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
            'proposed_amount_minor' => 100_000,
            'currency' => 'USD',
            'title' => 'Accepted title',
        ]);
        $closeDate = now()->addMonths(2)->toDateString();

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}", [
                'title' => 'Updated accepted title',
                'description' => 'Revised non-financial details.',
                'expectedCloseDate' => $closeDate,
                'proposedAmount' => '1000.00',
                'currency' => 'USD',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated accepted title')
            ->assertJsonPath('data.description', 'Revised non-financial details.')
            ->assertJsonPath('data.expectedCloseDate', $closeDate)
            ->assertJsonPath('data.proposedAmount', '1000.00')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.financialTermsLocked', true);

        $deal->refresh();
        $this->assertSame(100_000, $deal->proposed_amount_minor);
        $this->assertSame('USD', $deal->currency->value);
        $this->assertDatabaseHas('deal_activities', [
            'deal_id' => $deal->id,
            'actor_id' => $investor->id,
            'action' => DealActivityAction::DetailsUpdated->value,
        ]);
    }

    public function test_pending_escrow_blocks_deal_closure(): void
    {
        [$deal, $entrepreneur, $investor, $escrowId] = $this->acceptedDealWithEscrow();

        $this->assertSame(EscrowStatus::Pending, $this->escrowStatus($escrowId));

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'closed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $deal->refresh();
        $this->assertSame(DealStatus::Accepted, $deal->status);
        $this->assertNull($deal->closed_at);
    }

    public function test_funded_escrow_blocks_deal_closure(): void
    {
        [$deal, $entrepreneur, $investor, $escrowId] = $this->acceptedDealWithEscrow();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'deal-close-funded'])
            ->assertOk()
            ->assertJsonPath('data.status', 'funded');

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'closed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $deal->refresh();
        $this->assertSame(DealStatus::Accepted, $deal->status);
        $this->assertNull($deal->closed_at);
    }

    public function test_release_requested_escrow_blocks_deal_closure(): void
    {
        [$deal, $entrepreneur, $investor, $escrowId] = $this->acceptedDealWithEscrow();

        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$escrowId}/fund", ['idempotencyKey' => 'deal-close-release'])
            ->assertOk();

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$escrowId}/request-release")
            ->assertOk()
            ->assertJsonPath('data.status', 'release_requested');

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$deal->public_id}/status", ['status' => 'closed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $deal->refresh();
        $this->assertSame(DealStatus::Accepted, $deal->status);
        $this->assertNull($deal->closed_at);
    }

    public function test_deal_can_close_after_the_escrow_is_cancelled_refunded_or_released(): void
    {
        // Cancelled pending escrow.
        [$cancelledDeal, $entrepreneur, $investor, $cancelledEscrowId] = $this->acceptedDealWithEscrow();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$cancelledEscrowId}/cancel", ['reason' => 'No longer needed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->actingAs($investor)
            ->patchJson("/api/v1/deals/{$cancelledDeal->public_id}/status", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $cancelledDeal->refresh();
        $this->assertSame(DealStatus::Closed, $cancelledDeal->status);
        $this->assertNotNull($cancelledDeal->closed_at);

        // Refunded funded escrow.
        [$refundedDeal, $entrepreneur, $investor, $refundedEscrowId] = $this->acceptedDealWithEscrow();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$refundedEscrowId}/fund", ['idempotencyKey' => 'deal-close-refund'])
            ->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$refundedEscrowId}/refund", ['idempotencyKey' => 'deal-close-refund-out'])
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$refundedDeal->public_id}/status", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $refundedWallet = Wallet::query()->where('user_id', $investor->id)->firstOrFail();
        $this->assertSame(100_000, $refundedWallet->balance_minor);
        $this->assertSame(0, $refundedWallet->reserved_minor);

        // Released escrow after a release request.
        [$releasedDeal, $entrepreneur, $investor, $releasedEscrowId] = $this->acceptedDealWithEscrow();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$releasedEscrowId}/fund", ['idempotencyKey' => 'deal-close-release-in'])
            ->assertOk();
        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/escrows/{$releasedEscrowId}/request-release")
            ->assertOk();
        $this->actingAs($investor)
            ->postJson("/api/v1/escrows/{$releasedEscrowId}/release", ['idempotencyKey' => 'deal-close-release-out'])
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $this->actingAs($entrepreneur)
            ->patchJson("/api/v1/deals/{$releasedDeal->public_id}/status", ['status' => 'closed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $beneficiaryWallet = Wallet::query()->where('user_id', $entrepreneur->id)->firstOrFail();
        $this->assertSame(100_000, $beneficiaryWallet->balance_minor);
    }

    /**
     * @return array{0: Deal, 1: User, 2: User, 3: string}
     */
    private function acceptedDealWithEscrow(): array
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();
        $deal = $this->makeDeal($entrepreneur, $investor, [
            'status' => DealStatus::Accepted,
            'accepted_at' => now(),
            'proposed_amount_minor' => 100_000,
            'currency' => 'USD',
        ]);
        Wallet::factory()->forUser($investor)->withBalance(100_000)->create();

        $escrowId = (string) $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/escrow", [])
            ->assertCreated()
            ->json('data.id');

        return [$deal, $entrepreneur, $investor, $escrowId];
    }

    private function escrowStatus(string $escrowId): EscrowStatus
    {
        return DealEscrow::query()->where('public_id', $escrowId)->firstOrFail()->status;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeDeal(User $entrepreneur, User $investor, array $overrides = []): Deal
    {
        return Deal::factory()->create(array_merge([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'title' => 'Series A round',
            'proposed_amount_minor' => 150_000_000,
            'currency' => 'USD',
            'status' => DealStatus::Proposed,
            'last_activity_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(User $counterpart, array $overrides = []): array
    {
        return array_merge([
            'counterpartId' => $counterpart->public_id,
            'title' => 'Series A round',
            'description' => 'Growth capital for expansion.',
            'proposedAmount' => '1500000.00',
            'currency' => 'USD',
            'expectedCloseDate' => now()->addMonth()->toDateString(),
        ], $overrides);
    }
}
