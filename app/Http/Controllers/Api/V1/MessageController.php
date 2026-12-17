<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\MessageIndexRequest;
use App\Http\Requests\Messaging\StoreMessageRequest;
use App\Http\Resources\MessageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

class MessageController extends Controller
{
    use RespondsWithPagination;

    public function index(MessageIndexRequest $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $validated = $request->validated();
        $perPage = (int) ($validated['per_page'] ?? 50);
        $after = $validated['after'] ?? null;

        $query = $conversation->messages()->with('sender');

        if (is_string($after) && $after !== '') {
            // Polling path: return only messages newer than the last one the client has.
            $afterId = $conversation->messages()->where('public_id', $after)->value('id');
            $paginator = $query
                ->where('id', '>', $afterId ?? PHP_INT_MAX)
                ->orderBy('id')
                ->paginate($perPage);
            $messages = $paginator->getCollection();
        } else {
            // Latest page, returned oldest-first so the UI renders chronologically.
            $paginator = $query->orderByDesc('id')->paginate($perPage);
            $messages = $paginator->getCollection()->reverse()->values();
        }

        $conversation->load('participants');

        foreach ($messages as $message) {
            $message->setRelation('conversation', $conversation);
        }

        return ApiResponse::success(
            MessageResource::collection($messages)->resolve(),
            'Messages retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreMessageRequest $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('sendMessage', $conversation);

        /** @var User $viewer */
        $viewer = $request->user();
        $body = (string) $request->validated('body');

        $this->assertWithinRecipientLimit($conversation, $viewer);

        $message = DB::transaction(function () use ($conversation, $viewer, $body): Message {
            $message = $conversation->messages()->create([
                'sender_id' => $viewer->id,
                'body' => $body,
            ]);

            $conversation->forceFill(['last_message_at' => $message->created_at])->save();

            // Sending implies the sender has read everything up to this point.
            $conversation->participants()
                ->where('user_id', $viewer->id)
                ->update(['last_read_at' => now()]);

            return $message;
        });

        $message->load('sender');
        $conversation->load('participants');
        $message->setRelation('conversation', $conversation);

        return ApiResponse::success(new MessageResource($message), 'Message sent.', 201);
    }

    /**
     * Throttle messages by sender and recipient rather than by conversation or
     * IP. A user who has exhausted one thread cannot flood that counterpart,
     * while their other conversations remain unaffected.
     */
    private function assertWithinRecipientLimit(Conversation $conversation, User $sender): void
    {
        $recipientKey = $conversation->participants()
            ->where('user_id', '!=', $sender->id)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->implode(',');

        $key = 'messages:recipient:'.$sender->id.':'.($recipientKey !== ''
            ? $recipientKey
            : 'conversation:'.$conversation->id);

        $maxAttempts = max(1, (int) config('messaging.max_per_recipient_per_minute', 20));
        $decaySeconds = max(1, (int) config('messaging.decay_seconds', 60));

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException('Too many messages to this recipient.', null, [
                'Retry-After' => RateLimiter::availableIn($key),
                'X-RateLimit-Limit' => $maxAttempts,
                'X-RateLimit-Remaining' => 0,
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}
