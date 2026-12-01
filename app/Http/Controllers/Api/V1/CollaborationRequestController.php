<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CollaborationRequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collaboration\StoreCollaborationRequestRequest;
use App\Http\Requests\Collaboration\UpdateCollaborationRequestRequest;
use App\Http\Resources\CollaborationRequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\CollaborationRequest;
use App\Models\User;
use App\Services\CollaborationNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollaborationRequestController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly CollaborationNotificationService $notifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'string', 'in:incoming,outgoing,all'],
            'status' => ['sometimes', 'string', 'in:pending,accepted,declined,cancelled'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $viewer */
        $viewer = $request->user();
        $type = $validated['type'] ?? 'all';

        $query = CollaborationRequest::query()->with($this->participantRelations());

        if ($type === 'incoming') {
            $query->incomingFor($viewer);
        } elseif ($type === 'outgoing') {
            $query->outgoingFor($viewer);
        } else {
            $query->where(function ($inner) use ($viewer): void {
                $inner->where('sender_id', $viewer->id)
                    ->orWhere('recipient_id', $viewer->id);
            });
        }

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            CollaborationRequestResource::collection($paginator->getCollection())->resolve(),
            'Collaboration requests retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreCollaborationRequestRequest $request): JsonResponse
    {
        /** @var User $sender */
        $sender = $request->user();
        $validated = $request->validated();

        $result = DB::transaction(function () use ($sender, $validated): CollaborationRequest {
            /** @var User $recipient */
            $recipient = User::query()
                ->where('public_id', $validated['recipientId'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($sender->is($recipient)) {
                throw ValidationException::withMessages([
                    'recipientId' => 'You cannot send a collaboration request to yourself.',
                ]);
            }

            if (! $this->rolesAreCompatible($sender, $recipient)) {
                throw ValidationException::withMessages([
                    'recipientId' => 'Collaboration requests require one entrepreneur and one investor.',
                ]);
            }

            $pendingKey = CollaborationRequest::pendingKeyFor($sender->id, $recipient->id);

            $alreadyPending = CollaborationRequest::query()
                ->where('active_pending_key', $pendingKey)
                ->exists();

            if ($alreadyPending) {
                throw ValidationException::withMessages([
                    'recipientId' => 'A pending collaboration request already exists with this user.',
                ]);
            }

            $collaborationRequest = CollaborationRequest::create([
                'sender_id' => $sender->id,
                'recipient_id' => $recipient->id,
                'message' => $validated['message'] ?? null,
                'status' => CollaborationRequestStatus::Pending,
                'active_pending_key' => $pendingKey,
            ]);

            $this->notifications->requestReceived($collaborationRequest);

            return $collaborationRequest;
        });

        return ApiResponse::success(
            new CollaborationRequestResource($result->load($this->participantRelations())),
            'Collaboration request sent.',
            201,
        );
    }

    public function update(
        UpdateCollaborationRequestRequest $request,
        CollaborationRequest $collaborationRequest,
    ): JsonResponse {
        /** @var User $viewer */
        $viewer = $request->user();
        $status = CollaborationRequestStatus::from($request->validated('status'));

        $result = DB::transaction(function () use ($viewer, $status, $collaborationRequest): CollaborationRequest {
            /** @var CollaborationRequest $locked */
            $locked = CollaborationRequest::query()
                ->whereKey($collaborationRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isSender = $viewer->id === $locked->sender_id;
            $isRecipient = $viewer->id === $locked->recipient_id;

            if ($status === CollaborationRequestStatus::Cancelled && ! $isSender) {
                abort(403, 'Only the sender can cancel this collaboration request.');
            }

            if (in_array($status, [CollaborationRequestStatus::Accepted, CollaborationRequestStatus::Declined], true) && ! $isRecipient) {
                abort(403, 'Only the recipient can respond to this collaboration request.');
            }

            if ($locked->status !== CollaborationRequestStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'This collaboration request has already been resolved.',
                ]);
            }

            $locked->status = $status;
            $locked->active_pending_key = null;

            if ($status === CollaborationRequestStatus::Cancelled) {
                $locked->cancelled_at = now();
            } else {
                $locked->responded_at = now();
            }

            $locked->save();

            $this->notifications->statusChanged($locked, $viewer);

            return $locked;
        });

        return ApiResponse::success(
            new CollaborationRequestResource($result->load($this->participantRelations())),
            'Collaboration request updated.',
        );
    }

    private function rolesAreCompatible(User $sender, User $recipient): bool
    {
        return ($sender->role === UserRole::Entrepreneur && $recipient->role === UserRole::Investor)
            || ($sender->role === UserRole::Investor && $recipient->role === UserRole::Entrepreneur);
    }

    /**
     * @return array<int, string>
     */
    private function participantRelations(): array
    {
        return [
            'sender.entrepreneurProfile',
            'sender.investorProfile',
            'recipient.entrepreneurProfile',
            'recipient.investorProfile',
        ];
    }
}
