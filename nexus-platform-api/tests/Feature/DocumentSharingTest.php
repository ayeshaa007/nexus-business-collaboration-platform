<?php

namespace Tests\Feature;

use App\Enums\DocumentCategory;
use App\Enums\DocumentSharePermission;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentSharingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function uploadDocument(User $owner): Document
    {
        $response = $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->createWithContent('contract.pdf', 'contract body'),
                'category' => DocumentCategory::Legal->value,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        return Document::query()
            ->where('public_id', $response->json('data.id'))
            ->firstOrFail();
    }

    /**
     * Share a document through the API and return the share payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function shareDocument(
        User $owner,
        Document $document,
        User $recipient,
        array $overrides = [],
    ): array {
        return $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', array_merge([
                'recipientId' => $recipient->public_id,
                'permission' => DocumentSharePermission::View->value,
            ], $overrides))
            ->assertCreated()
            ->json('data');
    }

    public function test_owner_can_share_a_document_with_view_permission(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $response = $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'view',
            ])
            ->assertCreated()
            ->assertJsonPath('data.permission', 'view')
            ->assertJsonPath('data.recipient.id', $recipient->public_id)
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.revokedAt', null);

        $this->assertDatabaseHas('document_shares', [
            'document_id' => $document->id,
            'shared_with_user_id' => $recipient->id,
            'shared_by_user_id' => $owner->id,
            'permission' => 'view',
            'revoked_at' => null,
        ]);

        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'shared',
        ]);

        $this->assertNotNull($response->json('data.id'));
    }

    public function test_owner_can_share_with_download_permission_and_expiry(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);
        $expiresAt = now()->addWeek();

        $response = $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'download',
                'expiresAt' => $expiresAt->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.permission', 'download')
            ->assertJsonPath('data.isActive', true);

        $this->assertNotNull($response->json('data.expiresAt'));
    }

    public function test_non_owner_cannot_share_a_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $stranger = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
            'recipientId' => $viewer->public_id,
            'permission' => 'view',
        ])->assertCreated();

        $this->actingAs($viewer)->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
            'recipientId' => $stranger->public_id,
            'permission' => 'download',
        ])->assertForbidden();
    }

    public function test_document_cannot_be_shared_with_its_owner(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $owner->public_id,
                'permission' => 'view',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recipientId');
    }

    public function test_document_cannot_be_shared_with_an_admin(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $admin = User::factory()->admin()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $admin->public_id,
                'permission' => 'view',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recipientId');
    }

    public function test_share_requires_an_existing_recipient(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ',
                'permission' => 'view',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recipientId');
    }

    public function test_duplicate_active_share_is_rejected(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->shareDocument($owner, $document, $recipient);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'download',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('recipientId');

        $this->assertSame(1, DocumentShare::query()->where('document_id', $document->id)->count());
    }

    public function test_revoked_share_can_be_reactivated(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $share = $this->shareDocument($owner, $document, $recipient);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id.'/shares/'.$share['id'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'download',
            ])
            ->assertOk()
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.revokedAt', null)
            ->assertJsonPath('data.permission', 'download');

        $this->assertSame(1, DocumentShare::query()->where('document_id', $document->id)->count());
    }

    public function test_expired_share_can_be_reactivated(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $share = $this->shareDocument($owner, $document, $recipient, [
            'expiresAt' => now()->addDay()->toIso8601String(),
        ]);

        DocumentShare::query()
            ->where('public_id', $share['id'])
            ->update(['expires_at' => now()->subDay()]);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'view',
                'expiresAt' => now()->addWeek()->toIso8601String(),
            ])
            ->assertOk()
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.isExpired', false);
    }

    public function test_share_expiry_must_be_in_the_future(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'view',
                'expiresAt' => now()->subDay()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('expiresAt');
    }

    public function test_invalid_permission_is_rejected(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'admin',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permission');
    }

    public function test_owner_can_list_shares(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $first = User::factory()->investor()->create();
        $second = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->shareDocument($owner, $document, $first);
        $this->shareDocument($owner, $document, $second);

        $response = $this->actingAs($owner)
            ->getJson('/api/v1/documents/'.$document->public_id.'/shares')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $this->assertCount(2, $response->json('data'));
    }

    public function test_non_owner_cannot_list_shares(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->shareDocument($owner, $document, $viewer);

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id.'/shares')
            ->assertForbidden();
    }

    public function test_owner_can_revoke_a_share_and_recipient_loses_access(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $share = $this->shareDocument($owner, $document, $recipient, [
            'permission' => 'download',
        ]);

        $this->actingAs($recipient)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id.'/shares/'.$share['id'])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        $this->assertNotNull(
            DocumentShare::query()->where('public_id', $share['id'])->value('revoked_at'),
        );

        $this->actingAs($recipient)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertForbidden();

        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'share_revoked',
        ]);
    }

    public function test_non_owner_cannot_revoke_a_share(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $share = $this->shareDocument($owner, $document, $recipient);

        $this->actingAs($recipient)
            ->deleteJson('/api/v1/documents/'.$document->public_id.'/shares/'.$share['id'])
            ->assertForbidden();

        $this->assertDatabaseHas('document_shares', [
            'public_id' => $share['id'],
            'revoked_at' => null,
        ]);
    }

    public function test_share_must_belong_to_the_document_in_the_route(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $recipient = User::factory()->investor()->create();
        $first = $this->uploadDocument($owner);
        $second = $this->uploadDocument($owner);

        $share = $this->shareDocument($owner, $second, $recipient);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$first->public_id.'/shares/'.$share['id'])
            ->assertNotFound();
    }
}
