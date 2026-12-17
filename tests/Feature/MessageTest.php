<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create a direct conversation through the API and return its public id.
     */
    private function createConversation(User $starter, User $other): string
    {
        return $this->actingAs($starter)
            ->postJson('/api/v1/conversations', ['participantId' => $other->public_id])
            ->assertCreated()
            ->json('data.id');
    }

    public function test_participant_can_send_a_message(): void
    {
        $investor = User::factory()->investor()->create(['name' => 'Michael Rodriguez']);
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', [
                'body' => '  Looking forward to our call.  ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Looking forward to our call.')
            ->assertJsonPath('data.senderId', $investor->public_id)
            ->assertJsonPath('data.conversationId', $conversationId);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => Conversation::query()->where('public_id', $conversationId)->value('id'),
            'sender_id' => $investor->id,
            'body' => 'Looking forward to our call.',
        ]);
    }

    public function test_empty_and_whitespace_only_messages_are_rejected(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => '     '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_message_body_has_a_maximum_length(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', [
                'body' => str_repeat('a', 5001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);
    }

    public function test_non_participant_cannot_read_or_send_messages(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $outsider = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Private message'])
            ->assertCreated();

        $this->actingAs($outsider)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages')
            ->assertForbidden();

        $this->actingAs($outsider)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Intruder'])
            ->assertForbidden();

        $this->assertDatabaseMissing('messages', ['body' => 'Intruder']);
    }

    public function test_messages_are_returned_in_chronological_order(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'First'])
            ->assertCreated();

        $this->travel(1)->minutes();

        $this->actingAs($entrepreneur)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Second'])
            ->assertCreated();

        $this->travel(1)->minutes();

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Third'])
            ->assertCreated();

        $response = $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3);

        $bodies = collect($response->json('data'))->pluck('body')->all();
        $this->assertSame(['First', 'Second', 'Third'], $bodies);
    }

    public function test_unread_counts_track_incoming_messages(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'One'])
            ->assertCreated();
        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Two'])
            ->assertCreated();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/conversations')
            ->assertJsonPath('data.0.unreadCount', 2);

        // The sender has no unread messages of their own.
        $this->actingAs($investor)
            ->getJson('/api/v1/conversations')
            ->assertJsonPath('data.0.unreadCount', 0);

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/conversations/'.$conversationId.'/read')
            ->assertOk();

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/conversations')
            ->assertJsonPath('data.0.unreadCount', 0);
    }

    public function test_read_receipts_mark_sender_messages_as_read(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Have you seen this?'])
            ->assertCreated()
            ->assertJsonPath('data.isRead', false);

        $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages')
            ->assertJsonPath('data.0.isRead', false);

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/conversations/'.$conversationId.'/read')
            ->assertOk();

        $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages')
            ->assertJsonPath('data.0.isRead', true);
    }

    public function test_after_parameter_returns_only_newer_messages(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $firstId = $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'One'])
            ->json('data.id');

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Two'])
            ->assertCreated();
        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Three'])
            ->assertCreated();

        $response = $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages?after='.$firstId)
            ->assertOk();

        $bodies = collect($response->json('data'))->pluck('body')->all();
        $this->assertSame(['Two', 'Three'], $bodies);
    }

    public function test_messages_are_paginated(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        foreach (range(1, 5) as $index) {
            $this->actingAs($investor)
                ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Message '.$index])
                ->assertCreated();
            $this->travel(1)->seconds();
        }

        $response = $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 5)
            ->assertJsonPath('meta.pagination.perPage', 2)
            ->assertJsonPath('meta.pagination.lastPage', 3);

        // Page one holds the most recent messages, returned oldest-first.
        $this->assertSame(['Message 4', 'Message 5'], collect($response->json('data'))->pluck('body')->all());

        $older = $this->actingAs($investor)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages?per_page=2&page=2')
            ->assertOk();

        $this->assertSame(['Message 2', 'Message 3'], collect($older->json('data'))->pluck('body')->all());
    }

    public function test_cross_user_privacy_isolates_conversations(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $outsider = User::factory()->entrepreneur()->create();
        $conversationId = $this->createConversation($investor, $entrepreneur);

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$conversationId.'/messages', ['body' => 'Confidential'])
            ->assertCreated();

        $this->actingAs($outsider)
            ->getJson('/api/v1/conversations')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        $this->actingAs($outsider)
            ->getJson('/api/v1/conversations/'.$conversationId)
            ->assertForbidden();

        $this->actingAs($outsider)
            ->getJson('/api/v1/conversations/'.$conversationId.'/messages')
            ->assertForbidden();
    }

    public function test_messages_are_throttled_per_sender_and_recipient(): void
    {
        config()->set('messaging.max_per_recipient_per_minute', 2);

        $investor = User::factory()->investor()->create();
        $firstRecipient = User::factory()->entrepreneur()->create();
        $secondRecipient = User::factory()->entrepreneur()->create();
        $firstConversation = $this->createConversation($investor, $firstRecipient);
        $secondConversation = $this->createConversation($investor, $secondRecipient);

        foreach (range(1, 2) as $index) {
            $this->actingAs($investor)
                ->postJson('/api/v1/conversations/'.$firstConversation.'/messages', [
                    'body' => 'Message '.$index,
                ])
                ->assertCreated();
        }

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$firstConversation.'/messages', [
                'body' => 'One too many',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseMissing('messages', ['body' => 'One too many']);

        // Another recipient has a separate allowance.
        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$secondConversation.'/messages', [
                'body' => 'Different recipient',
            ])
            ->assertCreated();

        // The first recipient accepts messages again after the window passes.
        $this->travel(61)->seconds();

        $this->actingAs($investor)
            ->postJson('/api/v1/conversations/'.$firstConversation.'/messages', [
                'body' => 'After the window',
            ])
            ->assertCreated();
    }
}
