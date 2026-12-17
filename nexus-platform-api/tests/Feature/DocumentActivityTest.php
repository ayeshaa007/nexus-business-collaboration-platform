<?php

namespace Tests\Feature;

use App\Enums\DocumentCategory;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentActivityTest extends TestCase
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
                'file' => UploadedFile::fake()->createWithContent('activity.pdf', 'activity body'),
                'category' => DocumentCategory::Other->value,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        return Document::query()
            ->where('public_id', $response->json('data.id'))
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function shareDocument(User $owner, Document $document, User $recipient): array
    {
        return $this->actingAs($owner)
            ->postJson('/api/v1/documents/'.$document->public_id.'/shares', [
                'recipientId' => $recipient->public_id,
                'permission' => 'download',
            ])
            ->assertCreated()
            ->json('data');
    }

    public function test_document_lifecycle_actions_are_logged(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);
        $share = $this->shareDocument($owner, $document, $viewer);

        $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $this->actingAs($viewer)
            ->get('/api/v1/documents/'.$document->public_id.'/download')
            ->assertOk();

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id.'/shares/'.$share['id'])
            ->assertOk();

        $this->actingAs($owner)
            ->deleteJson('/api/v1/documents/'.$document->public_id)
            ->assertOk();

        $actions = DocumentActivityLog::query()
            ->where('document_id', $document->id)
            ->orderBy('id')
            ->get()
            ->map(fn (DocumentActivityLog $log): string => $log->action->value)
            ->all();

        $this->assertSame(
            ['uploaded', 'shared', 'viewed', 'downloaded', 'share_revoked', 'deleted'],
            $actions,
        );
    }

    public function test_owner_can_view_activity_with_share_metadata(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);
        $this->shareDocument($owner, $document, $viewer);

        $response = $this->actingAs($owner)
            ->getJson('/api/v1/documents/'.$document->public_id.'/activity')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $shared = collect($response->json('data'))->firstWhere('action', 'shared');

        $this->assertNotNull($shared);
        $this->assertSame($viewer->public_id, $shared['metadata']['recipientId']);
        $this->assertSame('download', $shared['metadata']['permission']);
    }

    public function test_shared_user_can_view_activity_but_metadata_is_redacted(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $viewer = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);
        $this->shareDocument($owner, $document, $viewer);

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/documents/'.$document->public_id.'/activity')
            ->assertOk();

        $shared = collect($response->json('data'))->firstWhere('action', 'shared');

        $this->assertNotNull($shared);
        $this->assertSame([], $shared['metadata']);
    }

    public function test_unrelated_user_cannot_view_document_activity(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $stranger = User::factory()->investor()->create();
        $document = $this->uploadDocument($owner);

        $this->actingAs($stranger)
            ->getJson('/api/v1/documents/'.$document->public_id.'/activity')
            ->assertForbidden();
    }

    public function test_document_activity_requires_authentication(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $document = Document::factory()->for($owner, 'owner')->create();

        $this->getJson('/api/v1/documents/'.$document->public_id.'/activity')
            ->assertUnauthorized();
    }
}
