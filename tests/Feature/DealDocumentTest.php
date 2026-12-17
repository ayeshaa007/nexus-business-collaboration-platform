<?php

namespace Tests\Feature;

use App\Enums\DealActivityAction;
use App\Enums\DealStatus;
use App\Enums\DocumentSharePermission;
use App\Models\Deal;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_can_link_an_authorized_document_and_counterpart_is_notified(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);

        $response = $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $document->public_id,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.id', $document->public_id)
            ->assertJsonPath('data.isOwner', true);

        $this->assertDatabaseHas('deal_documents', [
            'deal_id' => $deal->id,
            'document_id' => $document->id,
            'linked_by_user_id' => $entrepreneur->id,
        ]);

        $this->assertDatabaseHas('deal_activities', [
            'deal_id' => $deal->id,
            'actor_id' => $entrepreneur->id,
            'action' => DealActivityAction::DocumentLinked->value,
        ]);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'actor_id' => $entrepreneur->id,
            'type' => 'deal_document_linked',
        ]);
    }

    public function test_linking_the_same_document_twice_is_idempotent(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);

        $first = $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $document->public_id,
            ]);

        $second = $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $document->public_id,
            ]);

        $first->assertCreated();
        $second->assertOk();

        $this->assertSame(1, $deal->documents()->count());
        $this->assertSame(
            1,
            $deal->activities()->where('action', DealActivityAction::DocumentLinked->value)->count(),
        );
        $this->assertSame(
            1,
            $investor->userNotifications()->where('type', 'deal_document_linked')->count(),
        );
    }

    public function test_document_list_never_bypasses_phase_five_document_authorization(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create([
            'owner_id' => $entrepreneur->id,
            'original_name' => 'Pitch deck.pdf',
        ]);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $document->public_id,
            ])
            ->assertCreated();

        // The investor is a deal participant but has no document share yet.
        $this->actingAs($investor)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $document->shares()->create([
            'shared_with_user_id' => $investor->id,
            'shared_by_user_id' => $entrepreneur->id,
            'permission' => DocumentSharePermission::View,
        ]);

        $this->actingAs($investor)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $document->public_id)
            ->assertJsonPath('data.0.sharedWithMe', true);
    }

    public function test_participant_cannot_link_a_document_they_cannot_view(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $privateDocument = Document::factory()->create([
            'owner_id' => User::factory()->entrepreneur()->create()->id,
        ]);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $privateDocument->public_id,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('deal_documents', 0);
    }

    public function test_outsider_cannot_link_documents_to_a_deal(): void
    {
        [, , $deal] = $this->parties();
        $outsider = User::factory()->investor()->create();
        $document = Document::factory()->create(['owner_id' => $outsider->id]);

        $this->actingAs($outsider)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => $document->public_id,
            ])
            ->assertForbidden();
    }

    public function test_participant_can_unlink_a_document_and_activity_is_recorded(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);
        $deal->documents()->attach($document->id, ['linked_by_user_id' => $entrepreneur->id]);

        $this->actingAs($entrepreneur)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('deal_documents', [
            'deal_id' => $deal->id,
            'document_id' => $document->id,
        ]);

        $this->assertDatabaseHas('deal_activities', [
            'deal_id' => $deal->id,
            'actor_id' => $entrepreneur->id,
            'action' => DealActivityAction::DocumentUnlinked->value,
        ]);
    }

    public function test_unlink_requires_an_existing_link_and_document_access(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);

        $this->actingAs($entrepreneur)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertNotFound();

        $deal->documents()->attach($document->id, ['linked_by_user_id' => $entrepreneur->id]);

        $this->actingAs($investor)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertForbidden();
    }

    public function test_non_owner_who_did_not_link_the_document_cannot_unlink_it(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);
        $document->shares()->create([
            'shared_with_user_id' => $investor->id,
            'shared_by_user_id' => $entrepreneur->id,
            'permission' => DocumentSharePermission::View,
        ]);
        $deal->documents()->attach($document->id, ['linked_by_user_id' => $entrepreneur->id]);

        $this->actingAs($investor)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertOk()
            ->assertJsonPath('data.0.canUnlink', false);

        $this->actingAs($investor)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertForbidden();

        $this->assertDatabaseHas('deal_documents', [
            'deal_id' => $deal->id,
            'document_id' => $document->id,
        ]);

        $this->actingAs($entrepreneur)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertOk()
            ->assertJsonPath('data.0.canUnlink', true);

        $this->actingAs($entrepreneur)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertOk();

        $this->assertDatabaseMissing('deal_documents', [
            'deal_id' => $deal->id,
            'document_id' => $document->id,
        ]);
    }

    public function test_participant_who_linked_a_shared_document_can_unlink_it(): void
    {
        [$entrepreneur, $investor, $deal] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);
        $document->shares()->create([
            'shared_with_user_id' => $investor->id,
            'shared_by_user_id' => $entrepreneur->id,
            'permission' => DocumentSharePermission::View,
        ]);
        $deal->documents()->attach($document->id, ['linked_by_user_id' => $investor->id]);

        $this->actingAs($investor)
            ->getJson("/api/v1/deals/{$deal->public_id}/documents")
            ->assertOk()
            ->assertJsonPath('data.0.canUnlink', true);

        $this->actingAs($investor)
            ->deleteJson("/api/v1/deals/{$deal->public_id}/documents/{$document->public_id}")
            ->assertOk();

        $this->assertDatabaseMissing('deal_documents', [
            'deal_id' => $deal->id,
            'document_id' => $document->id,
        ]);
        $this->assertDatabaseHas('deal_activities', [
            'deal_id' => $deal->id,
            'actor_id' => $investor->id,
            'action' => DealActivityAction::DocumentUnlinked->value,
        ]);
    }

    public function test_terminal_deals_cannot_link_or_unlink_documents(): void
    {
        [$entrepreneur, $investor] = $this->parties();
        $document = Document::factory()->create(['owner_id' => $entrepreneur->id]);

        $closed = Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'status' => DealStatus::Closed,
            'closed_at' => now(),
        ]);

        $closed->documents()->attach($document->id, ['linked_by_user_id' => $entrepreneur->id]);

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$closed->public_id}/documents", [
                'documentId' => $document->public_id,
            ])
            ->assertForbidden();

        $this->actingAs($entrepreneur)
            ->deleteJson("/api/v1/deals/{$closed->public_id}/documents/{$document->public_id}")
            ->assertForbidden();
    }

    public function test_linking_requires_a_valid_document_id(): void
    {
        [$entrepreneur, , $deal] = $this->parties();

        $this->actingAs($entrepreneur)
            ->postJson("/api/v1/deals/{$deal->public_id}/documents", [
                'documentId' => 'does-not-exist',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('documentId');
    }

    /**
     * @return array{0: User, 1: User, 2: Deal}
     */
    private function parties(): array
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $deal = Deal::factory()->create([
            'entrepreneur_id' => $entrepreneur->id,
            'investor_id' => $investor->id,
            'initiated_by_id' => $entrepreneur->id,
            'status' => DealStatus::Proposed,
        ]);

        return [$entrepreneur, $investor, $deal];
    }
}
