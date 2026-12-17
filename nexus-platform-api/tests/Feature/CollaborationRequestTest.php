<?php

namespace Tests\Feature;

use App\Models\CollaborationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollaborationRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_collaboration_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/collaboration-requests')->assertUnauthorized();
        $this->postJson('/api/v1/collaboration-requests', [])->assertUnauthorized();
        $this->patchJson('/api/v1/collaboration-requests/anything', [])->assertUnauthorized();
    }

    public function test_investor_can_send_a_request_and_recipient_receives_a_notification(): void
    {
        $investor = User::factory()->investor()->create(['name' => 'Michael Rodriguez']);
        $entrepreneur = User::factory()->entrepreneur()->create(['name' => 'Sarah Johnson']);

        $response = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
                'message' => 'I would like to learn more about your startup.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.sender.id', $investor->public_id)
            ->assertJsonPath('data.recipient.id', $entrepreneur->public_id)
            ->assertJsonPath('data.canCancel', true)
            ->assertJsonPath('data.canRespond', false);

        $this->assertDatabaseHas('collaboration_requests', [
            'public_id' => $response->json('data.id'),
            'sender_id' => $investor->id,
            'recipient_id' => $entrepreneur->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'actor_id' => $investor->id,
            'type' => 'collaboration_request_received',
        ]);
    }

    public function test_entrepreneur_can_also_send_a_request_to_an_investor(): void
    {
        $entrepreneur = User::factory()->entrepreneur()->create();
        $investor = User::factory()->investor()->create();

        $this->actingAs($entrepreneur)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $investor->public_id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_users_cannot_send_requests_to_themselves(): void
    {
        $investor = User::factory()->investor()->create();

        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $investor->public_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recipientId']);
    }

    public function test_requests_require_compatible_roles_and_reject_admins(): void
    {
        $investor = User::factory()->investor()->create();
        $otherInvestor = User::factory()->investor()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $otherInvestor->public_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recipientId']);

        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $admin->public_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recipientId']);
    }

    public function test_duplicate_pending_requests_are_prevented(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $payload = [
            'recipientId' => $entrepreneur->public_id,
            'message' => 'First request',
        ];

        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', $payload)
            ->assertCreated();

        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['recipientId']);

        $this->assertSame(1, CollaborationRequest::query()->count());
        $this->assertSame(1, $entrepreneur->userNotifications()->count());
    }

    public function test_recipient_can_accept_a_request_and_sender_is_notified(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
                'message' => 'Let us collaborate.',
            ])
            ->json('data.id');

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, [
                'status' => 'accepted',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.canRespond', false)
            ->assertJsonPath('data.canCancel', false);

        $request = CollaborationRequest::query()->where('public_id', $requestId)->firstOrFail();

        $this->assertNotNull($request->responded_at);
        $this->assertNull($request->cancelled_at);
        $this->assertNull($request->active_pending_key);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'actor_id' => $entrepreneur->id,
            'type' => 'collaboration_request_accepted',
        ]);
    }

    public function test_recipient_can_decline_a_request_and_sender_is_notified(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, [
                'status' => 'declined',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $investor->id,
            'type' => 'collaboration_request_declined',
        ]);
    }

    public function test_sender_can_cancel_a_pending_request_and_recipient_is_notified(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($investor)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, [
                'status' => 'cancelled',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $request = CollaborationRequest::query()->where('public_id', $requestId)->firstOrFail();
        $this->assertNotNull($request->cancelled_at);
        $this->assertNull($request->responded_at);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $entrepreneur->id,
            'actor_id' => $investor->id,
            'type' => 'collaboration_request_cancelled',
        ]);

        // The pending slot is free again after cancellation.
        $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->assertCreated();
    }

    public function test_only_the_recipient_can_accept_or_decline(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $unrelated = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($investor)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($unrelated)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($unrelated)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'cancelled'])
            ->assertForbidden();
    }

    public function test_only_the_sender_can_cancel(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'cancelled'])
            ->assertForbidden();
    }

    public function test_resolved_requests_cannot_be_transitioned_again(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'accepted'])
            ->assertOk();

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'declined'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_users_only_see_their_incoming_and_outgoing_requests(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();
        $otherInvestor = User::factory()->investor()->create();
        $otherEntrepreneur = User::factory()->entrepreneur()->create();

        $incoming = CollaborationRequest::create([
            'sender_id' => $investor->id,
            'recipient_id' => $entrepreneur->id,
            'message' => 'Incoming',
            'status' => 'pending',
            'active_pending_key' => CollaborationRequest::pendingKeyFor($investor->id, $entrepreneur->id),
        ]);

        $outgoing = CollaborationRequest::create([
            'sender_id' => $entrepreneur->id,
            'recipient_id' => $otherInvestor->id,
            'message' => 'Outgoing',
            'status' => 'accepted',
            'responded_at' => now(),
        ]);

        CollaborationRequest::create([
            'sender_id' => $otherInvestor->id,
            'recipient_id' => $otherEntrepreneur->id,
            'message' => 'Not mine',
            'status' => 'pending',
            'active_pending_key' => CollaborationRequest::pendingKeyFor($otherInvestor->id, $otherEntrepreneur->id),
        ]);

        $response = $this->actingAs($entrepreneur)
            ->getJson('/api/v1/collaboration-requests')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($incoming->public_id));
        $this->assertTrue($ids->contains($outgoing->public_id));

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/collaboration-requests?type=incoming')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $incoming->public_id);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/collaboration-requests?type=outgoing')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $outgoing->public_id);

        $this->actingAs($entrepreneur)
            ->getJson('/api/v1/collaboration-requests?status=accepted')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $outgoing->public_id);
    }

    public function test_request_status_must_be_a_valid_transition_value(): void
    {
        $investor = User::factory()->investor()->create();
        $entrepreneur = User::factory()->entrepreneur()->create();

        $requestId = $this->actingAs($investor)
            ->postJson('/api/v1/collaboration-requests', [
                'recipientId' => $entrepreneur->public_id,
            ])
            ->json('data.id');

        $this->actingAs($entrepreneur)
            ->patchJson('/api/v1/collaboration-requests/'.$requestId, ['status' => 'pending'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
}
