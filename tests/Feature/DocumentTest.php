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

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Upload a document through the API and return its resource payload.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function uploadDocument(User $owner, array $overrides = []): array
    {
        $file = $overrides['file'] ?? UploadedFile::fake()->createWithContent('pitch-deck.pdf', '%PDF-1.4 test');
        unset($overrides['file']);

        return $this->actingAs($owner)
            ->post('/api/v1/documents', array_merge([
                'file' => $file,
                'category' => DocumentCategory::PitchDeck->value,
                'description' => 'Seed document',
            ], $overrides), ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeDocument(User $owner, array $attributes = []): Document
    {
        $document = Document::factory()->for($owner, 'owner')->create($attributes);
        Storage::disk('local')->put($document->stored_path, 'stored content');

        return $document;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function shareDocument(
        Document $document,
        User $recipient,
        User $sharedBy,
        array $attributes = [],
    ): DocumentShare {
        return DocumentShare::factory()->create(array_merge([
            'document_id' => $document->id,
            'shared_with_user_id' => $recipient->id,
            'shared_by_user_id' => $sharedBy->id,
            'permission' => DocumentSharePermission::View,
        ], $attributes));
    }

    public function test_document_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/documents')->assertUnauthorized();
        $this->postJson('/api/v1/documents', [])->assertUnauthorized();
        $this->getJson('/api/v1/documents/anything')->assertUnauthorized();
        $this->getJson('/api/v1/documents/anything/download')->assertUnauthorized();
        $this->deleteJson('/api/v1/documents/anything')->assertUnauthorized();
        $this->getJson('/api/v1/documents/anything/shares')->assertUnauthorized();
        $this->postJson('/api/v1/documents/anything/shares', [])->assertUnauthorized();
        $this->getJson('/api/v1/documents/anything/activity')->assertUnauthorized();
    }

    public function test_user_can_upload_a_document_to_private_storage(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $response = $this->actingAs($owner)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('Pitch Deck.pdf', '%PDF-1.4 content'),
            'category' => 'pitch_deck',
            'description' => 'Investor pitch deck',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Pitch Deck.pdf')
            ->assertJsonPath('data.category', 'pitch_deck')
            ->assertJsonPath('data.description', 'Investor pitch deck')
            ->assertJsonPath('data.owner.id', $owner->public_id)
            ->assertJsonPath('data.isOwner', true)
            ->assertJsonPath('data.permission', 'owner')
            ->assertJsonMissingPath('data.stored_path')
            ->assertJsonMissingPath('data.disk')
            ->assertJsonMissingPath('data.owner_id');

        $document = Document::query()->firstOrFail();

        $this->assertSame($owner->id, $document->owner_id);
        $this->assertSame(DocumentCategory::PitchDeck, $document->category);
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame('pdf', $document->extension);
        $this->assertStringStartsWith('documents/'.$owner->public_id.'/', $document->stored_path);
        $this->assertStringNotContainsString('Pitch Deck', $document->stored_path);

        Storage::disk('local')->assertExists($document->stored_path);

        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'uploaded',
        ]);
    }

    public function test_upload_rejects_disallowed_file_types(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->create('malware.php', 10, 'application/x-php'),
                'category' => 'other',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_upload_rejects_oversized_files(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->create('huge.pdf', 10241, 'application/pdf'),
                'category' => 'other',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_requires_a_file_and_category(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $this->actingAs($owner)
            ->post('/api/v1/documents', [], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file', 'category']);
    }

    public function test_uploaded_filename_is_sanitized(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $response = $this->actingAs($owner)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('../../evil.pdf', '%PDF-1.4 content'),
            'category' => 'other',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()->assertJsonPath('data.name', 'evil.pdf');
    }

    public function test_owner_can_view_a_document_and_it_logs_access(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($owner)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $document->public_id)
            ->assertJsonPath('data.isOwner', true);

        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'viewed',
        ]);
    }

    public function test_unrelated_user_cannot_view_or_download_a_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $stranger = User::factory()->investor()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($stranger)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertForbidden();

        $this->actingAs($stranger)
            ->getJson('/api/v1/documents/'.$document->public_id.'/download')
            ->assertForbidden();
    }

    public function test_admin_cannot_view_another_users_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $admin = User::factory()->admin()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($admin)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertForbidden();

        $listing = $this->actingAs($admin)->getJson('/api/v1/documents')->assertOk();
        $ids = collect($listing->json('data'))->pluck('id')->all();

        $this->assertNotContains($document->public_id, $ids);
    }

    public function test_owner_can_download_a_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($owner)
            ->get('/api/v1/documents/'.$document->public_id.'/download')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload($document->original_name);

        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'downloaded',
        ]);
    }

    public function test_download_returns_not_found_when_the_file_is_missing(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = Document::factory()->for($owner, 'owner')->create();

        $this->actingAs($owner)
            ->getJson('/api/v1/documents/'.$document->public_id.'/download')
            ->assertNotFound();
    }

    public function test_shared_user_with_view_permission_cannot_download(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->makeDocument($owner);

        $this->shareDocument($document, $viewer, $owner, [
            'permission' => DocumentSharePermission::View,
        ]);

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertOk()
            ->assertJsonPath('data.sharedWithMe', true)
            ->assertJsonPath('data.permission', 'view');

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id.'/download')
            ->assertForbidden();
    }

    public function test_shared_user_with_download_permission_can_download(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->makeDocument($owner);

        $this->shareDocument($document, $viewer, $owner, [
            'permission' => DocumentSharePermission::Download,
        ]);

        $this->actingAs($viewer)
            ->get('/api/v1/documents/'.$document->public_id.'/download')
            ->assertOk()
            ->assertDownload($document->original_name);
    }

    public function test_expired_and_revoked_shares_block_access(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $expiredViewer = User::factory()->investor()->create();
        $revokedViewer = User::factory()->investor()->create();

        $expiredDocument = $this->makeDocument($owner);
        $this->shareDocument($expiredDocument, $expiredViewer, $owner, [
            'expires_at' => now()->subMinute(),
        ]);

        $revokedDocument = $this->makeDocument($owner);
        $this->shareDocument($revokedDocument, $revokedViewer, $owner, [
            'revoked_at' => now(),
        ]);

        $this->actingAs($expiredViewer)
            ->getJson('/api/v1/documents/'.$expiredDocument->public_id)
            ->assertForbidden();

        $this->actingAs($revokedViewer)
            ->getJson('/api/v1/documents/'.$revokedDocument->public_id)
            ->assertForbidden();
    }

    public function test_deleted_document_is_hidden_from_owner_and_shared_users(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->makeDocument($owner);

        $this->shareDocument($document, $viewer, $owner);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);

        $this->actingAs($owner)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertNotFound();

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertNotFound();

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id.'/download')
            ->assertNotFound();
    }

    public function test_non_owner_cannot_delete_a_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->makeDocument($owner);

        $this->shareDocument($document, $viewer, $owner);

        $this->actingAs($viewer)
            ->deleteJson('/api/v1/documents/'.$document->public_id)
            ->assertForbidden();

        $this->assertNotSoftDeleted('documents', ['id' => $document->id]);
    }

    public function test_index_only_returns_documents_visible_to_the_viewer(): void
    {
        $ownerA = User::factory()->entrepreneur()->create();
        $ownerB = User::factory()->investor()->create();
        $viewer = User::factory()->investor()->create();

        $privateToA = $this->makeDocument($ownerA);
        $privateToB = $this->makeDocument($ownerB);
        $sharedWithViewer = $this->makeDocument($ownerB);
        $this->shareDocument($sharedWithViewer, $viewer, $ownerB);

        $response = $this->actingAs($viewer)->getJson('/api/v1/documents')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($sharedWithViewer->public_id, $ids);
        $this->assertNotContains($privateToA->public_id, $ids);
        $this->assertNotContains($privateToB->public_id, $ids);
    }

    public function test_index_supports_category_owner_and_search_filters(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        $pitch = $this->makeDocument($owner, [
            'original_name' => 'Seed Pitch Deck.pdf',
            'category' => DocumentCategory::PitchDeck,
        ]);
        $legal = $this->makeDocument($owner, [
            'original_name' => 'Investment Agreement.pdf',
            'category' => DocumentCategory::Legal,
        ]);
        $financial = $this->makeDocument($owner, [
            'original_name' => 'Financial Projections.xlsx',
            'category' => DocumentCategory::Financial,
            'description' => 'Five year forecast',
        ]);

        $byCategory = $this->actingAs($owner)
            ->getJson('/api/v1/documents?category=legal')
            ->assertOk();
        $this->assertSame([$legal->public_id], collect($byCategory->json('data'))->pluck('id')->all());

        $bySearch = $this->actingAs($owner)
            ->getJson('/api/v1/documents?search=Financial')
            ->assertOk();
        $this->assertSame([$financial->public_id], collect($bySearch->json('data'))->pluck('id')->all());

        $byOwner = $this->actingAs($owner)
            ->getJson('/api/v1/documents?owner='.$owner->public_id)
            ->assertOk();
        $this->assertCount(3, $byOwner->json('data'));
        $this->assertContains($pitch->public_id, collect($byOwner->json('data'))->pluck('id')->all());
    }

    public function test_index_supports_owned_and_shared_scopes(): void
    {
        $viewer = User::factory()->entrepreneur()->create();
        $otherOwner = User::factory()->investor()->create();

        $ownedOne = $this->makeDocument($viewer);
        $ownedTwo = $this->makeDocument($viewer);
        $shared = $this->makeDocument($otherOwner);
        $this->shareDocument($shared, $viewer, $otherOwner);

        $owned = $this->actingAs($viewer)->getJson('/api/v1/documents?scope=owned')->assertOk();
        $this->assertEqualsCanonicalizing(
            [$ownedOne->public_id, $ownedTwo->public_id],
            collect($owned->json('data'))->pluck('id')->all(),
        );

        $sharedOnly = $this->actingAs($viewer)->getJson('/api/v1/documents?scope=shared')->assertOk();
        $this->assertSame([$shared->public_id], collect($sharedOnly->json('data'))->pluck('id')->all());

        $all = $this->actingAs($viewer)->getJson('/api/v1/documents?scope=all')->assertOk();
        $this->assertCount(3, $all->json('data'));
    }

    public function test_index_paginates_documents(): void
    {
        $owner = User::factory()->entrepreneur()->create();

        foreach (range(1, 3) as $index) {
            $this->makeDocument($owner, ['original_name' => 'Document '.$index.'.pdf']);
        }

        $response = $this->actingAs($owner)
            ->getJson('/api/v1/documents?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonPath('meta.pagination.lastPage', 2)
            ->assertJsonPath('meta.pagination.currentPage', 1);

        $this->assertCount(2, $response->json('data'));
    }

    public function test_owner_can_delete_a_document(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);
        $this->assertDatabaseHas('document_activity_logs', [
            'document_id' => $document->id,
            'actor_id' => $owner->id,
            'action' => 'deleted',
        ]);
    }

    public function test_document_upload_enforces_per_user_file_count_quota(): void
    {
        config()->set('documents.max_per_user', 2);

        $owner = User::factory()->entrepreneur()->create();
        $this->uploadDocument($owner);
        $this->uploadDocument($owner);

        $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->createWithContent('third.pdf', '%PDF-1.4 third'),
                'category' => 'other',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 2);
        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_soft_deleted_documents_still_count_toward_quota(): void
    {
        config()->set('documents.max_per_user', 1);

        $owner = User::factory()->entrepreneur()->create();
        $document = $this->makeDocument($owner);

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);

        $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->createWithContent('replacement.pdf', '%PDF-1.4 replacement'),
                'category' => 'other',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame(1, Document::withTrashed()->count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_document_upload_enforces_per_user_storage_byte_quota(): void
    {
        config()->set('documents.max_storage_bytes_per_user', 20);

        $owner = User::factory()->entrepreneur()->create();
        $this->uploadDocument($owner, [
            'file' => UploadedFile::fake()->createWithContent('first.pdf', '%PDF-1.4 test'),
        ]);

        $this->actingAs($owner)
            ->post('/api/v1/documents', [
                'file' => UploadedFile::fake()->createWithContent('second.pdf', '%PDF-1.4 test2'),
                'category' => 'other',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }
}
