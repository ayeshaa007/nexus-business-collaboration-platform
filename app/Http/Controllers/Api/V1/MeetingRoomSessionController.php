<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MeetingSignalType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meeting\StoreMeetingSignalRequest;
use App\Http\Responses\ApiResponse;
use App\Models\MeetingRoom;
use App\Models\User;
use App\Services\MeetingRoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingRoomSessionController extends Controller
{
    public function __construct(
        private readonly MeetingRoomService $rooms,
    ) {}

    public function heartbeat(Request $request, MeetingRoom $room): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            $this->rooms->heartbeat($room, $actor, $this->token($request)),
            'Meeting room presence updated.',
        );
    }

    public function leave(Request $request, MeetingRoom $room): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            $this->rooms->leave($room, $actor, $this->token($request)),
            'You left the meeting room.',
        );
    }

    public function end(Request $request, MeetingRoom $room): JsonResponse
    {
        Gate::authorize('endRoom', $room->meeting);

        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            $this->rooms->end($room, $actor, $this->token($request)),
            'Meeting room ended.',
        );
    }

    public function signals(Request $request, MeetingRoom $room): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['sometimes', 'integer', 'min:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        return ApiResponse::success(
            $this->rooms->signals(
                $room,
                $actor,
                $this->token($request),
                (int) ($validated['since'] ?? 0),
            ),
            'Meeting signals retrieved.',
        );
    }

    public function storeSignal(StoreMeetingSignalRequest $request, MeetingRoom $room): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $target = null;

        if ($request->filled('targetId')) {
            $target = User::query()
                ->where('public_id', $request->validated('targetId'))
                ->first();
        }

        $payload = $this->rooms->postSignal(
            $room,
            $actor,
            $this->token($request),
            MeetingSignalType::from($request->validated('type')),
            $target,
            $request->validated('payload'),
        );

        return ApiResponse::success($payload, 'Meeting signal sent.', 201);
    }

    private function token(Request $request): ?string
    {
        $header = $request->header('X-Meeting-Token');

        return is_string($header) && $header !== '' ? $header : null;
    }
}
