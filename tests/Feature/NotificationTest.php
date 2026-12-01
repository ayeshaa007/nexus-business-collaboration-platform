<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->patchJson('/api/v1/notifications/read-all')->assertUnauthorized();
        $this->patchJson('/api/v1/notifications/anything/read')->assertUnauthorized();
    }

    public function test_users_only_see_their_own_notifications(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $other = User::factory()->investor()->create();

        $mine = UserNotification::create([
            'user_id' => $owner->id,
            'actor_id' => $other->id,
            'type' => 'collaboration_request_received',
            'title' => 'New request',
            'message' => 'You received a request.',
        ]);

        UserNotification::create([
            'user_id' => $other->id,
            'type' => 'collaboration_request_received',
            'title' => 'Other request',
            'message' => 'Not yours.',
        ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $mine->public_id)
            ->assertJsonPath('data.0.actor.id', $other->public_id)
            ->assertJsonPath('data.0.isRead', false);
    }

    public function test_unread_filter_and_pagination_are_supported(): void
    {
        $user = User::factory()->entrepreneur()->create();

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'test',
            'title' => 'Unread',
            'message' => 'Unread notification',
        ]);

        UserNotification::create([
            'user_id' => $user->id,
            'type' => 'test',
            'title' => 'Read',
            'message' => 'Read notification',
            'read_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.title', 'Unread');

        $this->actingAs($user)
            ->getJson('/api/v1/notifications?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.currentPage', 2);
    }

    public function test_user_can_mark_their_notification_as_read(): void
    {
        $user = User::factory()->entrepreneur()->create();

        $notification = UserNotification::create([
            'user_id' => $user->id,
            'type' => 'test',
            'title' => 'Read me',
            'message' => 'Read me',
        ]);

        $this->actingAs($user)
            ->patchJson('/api/v1/notifications/'.$notification->public_id.'/read')
            ->assertOk()
            ->assertJsonPath('data.isRead', true);

        $this->assertNotNull($notification->fresh()->read_at);

        // Marking an already-read notification is idempotent.
        $this->actingAs($user)
            ->patchJson('/api/v1/notifications/'.$notification->public_id.'/read')
            ->assertOk()
            ->assertJsonPath('data.isRead', true);
    }

    public function test_users_cannot_read_another_users_notification(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $other = User::factory()->investor()->create();

        $notification = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'test',
            'title' => 'Private',
            'message' => 'Private',
        ]);

        $this->actingAs($other)
            ->patchJson('/api/v1/notifications/'.$notification->public_id.'/read')
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_mark_all_read_only_updates_the_current_users_notifications(): void
    {
        $owner = User::factory()->entrepreneur()->create();
        $other = User::factory()->investor()->create();

        $first = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'test',
            'title' => 'One',
            'message' => 'One',
        ]);

        $second = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'test',
            'title' => 'Two',
            'message' => 'Two',
        ]);

        $foreign = UserNotification::create([
            'user_id' => $other->id,
            'type' => 'test',
            'title' => 'Foreign',
            'message' => 'Foreign',
        ]);

        $this->actingAs($owner)
            ->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated', 2);

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($foreign->fresh()->read_at);
    }
}
