<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingStatus;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\RespondMeetingInvitationRequest;
use App\Http\Resources\MeetingResource;
use App\Http\Responses\ApiResponse;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingInvitationController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly MeetingService $meetings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = Meeting::query()
            ->where('status', MeetingStatus::Scheduled)
            ->whereHas('participants', function ($query) use ($viewer): void {
                $query->where('user_id', $viewer->id)
                    ->where('invitation_status', MeetingInvitationStatus::Pending->value);
            })
            ->with(['organizer', 'deal', 'participants.user'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            MeetingResource::collection($paginator->getCollection())->resolve(),
            'Pending invitations retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function respond(RespondMeetingInvitationRequest $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('respondInvitation', $meeting);

        /** @var User $actor */
        $actor = $request->user();
        $meeting = $this->meetings->respond(
            $meeting,
            $actor,
            MeetingInvitationStatus::from($request->validated('status')),
        );

        $meeting->load(['organizer', 'deal', 'participants.user', 'room']);

        return ApiResponse::success(new MeetingResource($meeting), 'Invitation response recorded.');
    }
}
