<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversation_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/conversations')->assertUnauthorized();
        $this->postJson('/api/v1/conversations', [])->assertUnauthorized();
        $this->getJson('/api/v1/conversations/anything')->assertUnauthorized();
        $this->patchJson('/api/v1/conversations/anything/read')->assertUnauthorized();
        $this->getJson('/api/v1/conversations/anything/messages')->assertUnauthorized();
        $this->postJson('/api/v1/conversations/anything/messages', [])->assertUnauthorized();
    }

    public function test_user_can_create_a_direct_conversation(): void
    {
        $investor = User::factory()->investor()->create(['name' => 'Michael Rodriguez']);
        $entrepreneur = User::factory()->entrepreneur()->create(['name' => 'Sarah Johnson']);

        $response = $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->assertCreated()
            ->assertJsonPath('data.type', 'direct')
            ->assertJsonPath('data.counterpart.id', $entrepreneur->public_id)
            ->assertJsonPath('data.unreadCount', 0);

        $conversationId = $response->json('data.id');

        $this->assertDatabaseHas('conversations', ['public_id' => $conversationId]);
        $this->assertDatabaseHas('conversation_participants', [
            'user_id' => $investor->id,
        ]);
        $this->assertDatabaseHas('conversation_participants', [
            'user_id' => $entrepreneur->id,
        ]);
        $this->assertSame(2, Conversation::query()->firstOrFail()->participants()->count());
    }

    public function test_creating_the_same_direct_conversation_reuses_it(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $firstId = $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->assertCreated()
            ->json('data.id');

        // Same direction again.
        $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->assertOk()
            ->assertJsonPath('data.id', $firstId);

        // Reverse direction must resolve to the same thread.
        $this->actingAs($entrepreneur)
            ->postJson('/api/v1/conversations', ['participantId' => $investor->public_id])
            ->assertOk()
            ->assertJsonPath('data.id', $firstId);

        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_users_cannot_start_a_conversation_with_themselves(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/conversations', ['participantId' => $user->public_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participantId']);
    }

    public function test_administrators_cannot_be_conversation_participants(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($entrepreneur)
            ->postJson('/api/v1/conversations', ['participantId' => $admin->public_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participantId']);

        $this->actingAs($admin)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participantId']);
    }

    public function test_conversation_list_returns_only_own_threads_with_previews_and_unread_counts(): void
    {
        $viewer = User::factory()->investor()->create();
        $firstPartner = User::factory()->entrepreneur()->create(['name' => 'First Partner']);
        $secondPartner = User::factory()->entrepreneur()->create(['name' => 'Second Partner']);
        $stranger = User::factory()->entrepreneur()->create();

        $firstId = $this->actingAs($viewer)
            ->postJson('/api/v1/conversations', ['participantId' => $firstPartner->public_id])
            ->json('data.id');

        $this->actingAs($firstPartner)
            ->postJson('/api/v1/conversations/'.$firstId.'/messages', ['body' => 'Hello from the first partner.'])
            ->assertCreated();

        $this->travel(1)->minutes();

        $secondId = $this->actingAs($viewer)
            ->postJson('/api/v1/conversations', ['participantId' => $secondPartner->public_id])
            ->json('data.id');

        $this->actingAs($secondPartner)
            ->postJson('/api/v1/conversations/'.$secondId.'/messages', ['body' => 'Hello from the second partner.'])
            ->assertCreated();

        // A conversation that does not involve the viewer must never appear.
        $this->actingAs($firstPartner)
            ->postJson('/api/v1/conversations', ['participantId' => $stranger->public_id])
            ->assertCreated();

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('data.0.id', $secondId)
            ->assertJsonPath('data.0.lastMessage.body', 'Hello from the second partner.')
            ->assertJsonPath('data.0.unreadCount', 1)
            ->assertJsonPath('data.0.counterpart.id', $secondPartner->public_id)
            ->assertJsonPath('data.1.id', $firstId)
            ->assertJsonPath('data.1.unreadCount', 1);

        $this->assertCount(2, $response->json('data'));
    }

    public function test_conversation_details_are_limited_to_participants(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $outsider = User::factory()->entrepreneur()->create();

        $conversationId = $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->json('data.id');

        $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId)
            ->assertOk()
            ->assertJsonPath('data.id', $conversationId);

        $this->actingAs($outsider)
            ->getJson('/api/v1/conversations/'.$conversationId)
            ->assertForbidden();
    }

    public function test_marking_a_conversation_read_clears_the_unread_count(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $conversationId = $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->json('data.id');

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Are you available?'])
            ->assertCreated();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/conversations')
            ->assertJsonPath('data.0.unreadCount', 1);

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/conversations/'.$conversationId.'/read')
            ->assertOk()
            ->assertJsonPath('data.unreadCount', 0);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/conversations')
            ->assertJsonPath('data.0.unreadCount', 0);
    }

    public function test_non_participants_cannot_mark_a_conversation_read(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $outsider = User::factory()->entrepreneur()->create();

        $conversationId = $this->actingAs($investor)
            ->postJson('/api/v1/conversations', ['participantId' => $entrepreneur->public_id])
            ->json('data.id');

        $this->actingAs($outsider)
            ->patchJson('/api/v1/conversations/'.$conversationId.'/read')
            ->assertForbidden();
    }
}
