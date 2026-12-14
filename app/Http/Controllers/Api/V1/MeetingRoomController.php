<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeetingRoomResource;
use App\Http\Responses\ApiResponse;
use App\Models\Meeting;
use App\Models\MeetingRoom;
use App\Models\User;
use App\Services\MeetingRoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingRoomController extends Controller
{
    public function __construct(
        private readonly MeetingRoomService $rooms,
    ) {}

    public function show(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);

        /** @var User $viewer */
        $viewer = $request->user();

        return ApiResponse::success(
            $this->rooms->describe($meeting, $viewer),
            'Meeting room retrieved.',
        );
    }

    public function start(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('startRoom', $meeting);

        /** @var User $actor */
        $actor = $request->user();
        $room = $this->rooms->start($meeting, $actor);
        $this->loadRoom($room);

        return ApiResponse::success(
            ['room' => (new MeetingRoomResource($room))->resolve()],
            'Meeting room started.',
            201,
        );
    }

    public function join(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('joinRoom', $meeting);

        /** @var User $actor */
        $actor = $request->user();

        $payload = $this->rooms->join(
            $meeting,
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success($payload, 'Meeting room joined.');
    }

    private function loadRoom(MeetingRoom $room): void
    {
        $room->load(['meeting', 'sessions.user', 'startedBy', 'endedBy']);
    }
}
