<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MeetingStatus;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\CancelMeetingRequest;
use App\Http\Requests\Meeting\MeetingIndexRequest;
use App\Http\Requests\Meeting\StoreMeetingRequest;
use App\Http\Requests\Meeting\UpdateMeetingRequest;
use App\Http\Resources\MeetingResource;
use App\Http\Responses\ApiResponse;
use App\Models\Deal;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MeetingController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly MeetingService $meetings,
    ) {}

    public function index(MeetingIndexRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $validated = $request->validated();

        $query = Meeting::query()
            ->visibleTo($viewer)
            ->with(['organizer', 'deal', 'participants.user', 'room']);

        $statuses = $this->statusesFrom($validated['status'] ?? null);

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($request->boolean('upcoming')) {
            $query->where('starts_at', '>=', now());
        }

        if (! empty($validated['from'])) {
            $query->whereDate('starts_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('starts_at', '<=', $validated['to']);
        }

        if (! empty($validated['participant'])) {
            $participant = User::query()
                ->where('public_id', $validated['participant'])
                ->firstOrFail();

            $query->where(function (Builder $inner) use ($participant): void {
                $inner->where('organizer_id', $participant->id)
                    ->orWhereHas('participants', function (Builder $invitation) use ($participant): void {
                        $invitation->where('user_id', $participant->id);
                    });
            });
        }

        if (! empty($validated['organizer'])) {
            $organizer = $validated['organizer'] === 'me'
                ? $viewer
                : User::query()->where('public_id', $validated['organizer'])->firstOrFail();

            $query->where('organizer_id', $organizer->id);
        }

        if (! empty($validated['dealId'])) {
            $deal = Deal::query()
                ->where('public_id', $validated['dealId'])
                ->firstOrFail();

            $query->where('deal_id', $deal->id);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $like = '%'.$search.'%';

                $inner->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('agenda', 'like', $like)
                    ->orWhere('location', 'like', $like);
            });
        }

        $paginator = $query
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            MeetingResource::collection($paginator->getCollection())->resolve(),
            'Meetings retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreMeetingRequest $request): JsonResponse
    {
        Gate::authorize('create', Meeting::class);

        /** @var User $actor */
        $actor = $request->user();
        $meeting = $this->meetings->create($actor, $request->validated());
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Meeting scheduled.', 201);
    }

    public function show(Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Meeting retrieved.');
    }

    public function update(UpdateMeetingRequest $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('update', $meeting);

        /** @var User $actor */
        $actor = $request->user();
        $meeting = $this->meetings->update($meeting, $actor, $request->validated());
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Meeting updated.');
    }

    public function cancel(CancelMeetingRequest $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('cancel', $meeting);

        /** @var User $actor */
        $actor = $request->user();
        $meeting = $this->meetings->cancel($meeting, $actor, $request->validated('reason'));
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Meeting cancelled.');
    }

    public function complete(Meeting $meeting): JsonResponse
    {
        Gate::authorize('complete', $meeting);

        /** @var User $actor */
        $actor = request()->user();
        $meeting = $this->meetings->complete($meeting, $actor);
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Meeting completed.');
    }

    /**
     * @return array<int, string>
     */
    private function statusesFrom(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return collect(explode(',', $value))
            ->map(fn (string $status): string => trim($status))
            ->filter(fn (string $status): bool => MeetingStatus::tryFrom($status) !== null)
            ->unique()
            ->values()
            ->all();
    }

    private function loadMeeting(Meeting $meeting): void
    {
        $meeting->load(['organizer', 'deal', 'participants.user', 'room']);
    }
}
