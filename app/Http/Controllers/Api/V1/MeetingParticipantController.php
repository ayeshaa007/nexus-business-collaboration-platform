<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\StoreMeetingParticipantRequest;
use App\Http\Resources\MeetingParticipantResource;
use App\Http\Resources\MeetingResource;
use App\Http\Responses\ApiResponse;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MeetingParticipantController extends Controller
{
    public function __construct(
        private readonly MeetingService $meetings,
    ) {}

    public function index(Meeting $meeting): JsonResponse
    {
        Gate::authorize('viewParticipants', $meeting);

        $meeting->load('participants.user');

        return ApiResponse::success(
            MeetingParticipantResource::collection($meeting->participants)->resolve(),
            'Meeting participants retrieved.',
        );
    }

    public function store(StoreMeetingParticipantRequest $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('addParticipant', $meeting);

        /** @var User $actor */
        $actor = $request->user();
        $meeting = $this->meetings->addParticipants($meeting, $actor, $request->validated('participantIds'));
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Participants invited.', 201);
    }

    public function destroy(Meeting $meeting, User $user): JsonResponse
    {
        Gate::authorize('removeParticipant', $meeting);

        /** @var User $actor */
        $actor = request()->user();
        $meeting = $this->meetings->removeParticipant($meeting, $actor, $user);
        $this->loadMeeting($meeting);

        return ApiResponse::success(new MeetingResource($meeting), 'Participant removed.');
    }

    private function loadMeeting(Meeting $meeting): void
    {
        $meeting->load(['organizer', 'deal', 'participants.user', 'room']);
    }
}
