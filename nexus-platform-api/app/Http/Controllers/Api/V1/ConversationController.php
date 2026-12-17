<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\StoreConversationRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ConversationController extends Controller
{
    use RespondsWithPagination;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $viewer */
        $viewer = $request->user();

        $paginator = Conversation::query()
            ->forUser($viewer)
            ->with($this->relations())
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 30));

        $conversations = $paginator->getCollection();
        $this->attachUnreadCounts($conversations, $viewer);

        return ApiResponse::success(
            ConversationResource::collection($conversations)->resolve(),
            'Conversations retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreConversationRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        /** @var User $participant */
        $participant = User::query()
            ->where('public_id', $request->validated('participantId'))
            ->firstOrFail();

        if ($viewer->is($participant)) {
            throw ValidationException::withMessages([
                'participantId' => 'You cannot start a conversation with yourself.',
            ]);
        }

        if ($viewer->isAdmin() || $participant->isAdmin()) {
            throw ValidationException::withMessages([
                'participantId' => 'Messaging with administrator accounts is not available.',
            ]);
        }

        $directKey = Conversation::directKeyFor($viewer->id, $participant->id);

        try {
            [$conversation, $created] = DB::transaction(function () use ($directKey, $viewer, $participant): array {
                $existing = Conversation::query()
                    ->where('direct_key', $directKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    return [$existing, false];
                }

                $conversation = Conversation::create([
                    'type' => 'direct',
                    'direct_key' => $directKey,
                    'last_message_at' => now(),
                ]);

                $conversation->participants()->createMany([
                    ['user_id' => $viewer->id],
                    ['user_id' => $participant->id],
                ]);

                return [$conversation, true];
            });
        } catch (QueryException $exception) {
            // A concurrent request may have created the same direct thread.
            $conversation = Conversation::query()->where('direct_key', $directKey)->first();

            if ($conversation === null) {
                throw $exception;
            }

            $created = false;
        }

        $conversation->load($this->relations());
        $this->attachUnreadCounts(new EloquentCollection([$conversation]), $viewer);

        return ApiResponse::success(
            new ConversationResource($conversation),
            $created ? 'Conversation created.' : 'Conversation retrieved.',
            $created ? 201 : 200,
        );
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $conversation->load($this->relations());
        $this->attachUnreadCounts(new EloquentCollection([$conversation]), $request->user());

        return ApiResponse::success(new ConversationResource($conversation));
    }

    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('markRead', $conversation);

        /** @var User $viewer */
        $viewer = $request->user();

        $conversation->participants()
            ->where('user_id', $viewer->id)
            ->update(['last_read_at' => now()]);

        $conversation->load($this->relations());
        $this->attachUnreadCounts(new EloquentCollection([$conversation]), $viewer);

        return ApiResponse::success(
            new ConversationResource($conversation),
            'Conversation marked as read.',
        );
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'participants.user.entrepreneurProfile',
            'participants.user.investorProfile',
            'lastMessage.sender',
        ];
    }

    /**
     * Attach an unread message count to each conversation in a single query.
     *
     * @param  EloquentCollection<int, Conversation>  $conversations
     */
    private function attachUnreadCounts(EloquentCollection $conversations, User $viewer): void
    {
        if ($conversations->isEmpty()) {
            return;
        }

        $counts = Message::query()
            ->join('conversation_participants as cp', function ($join) use ($viewer): void {
                $join->on('cp.conversation_id', '=', 'messages.conversation_id')
                    ->where('cp.user_id', '=', $viewer->id);
            })
            ->whereIn('messages.conversation_id', $conversations->pluck('id'))
            ->where('messages.sender_id', '!=', $viewer->id)
            ->where(function ($query): void {
                $query->whereNull('cp.last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'cp.last_read_at');
            })
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id as conversation_id, count(*) as unread_count')
            ->pluck('unread_count', 'conversation_id');

        foreach ($conversations as $conversation) {
            $conversation->setAttribute('unread_count', (int) ($counts->get($conversation->id) ?? 0));
        }
    }
}
