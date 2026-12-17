<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeetingActivityResource;
use App\Http\Responses\ApiResponse;
use App\Models\Meeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingActivityController extends Controller
{
    use RespondsWithPagination;

    public function index(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('viewActivity', $meeting);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $meeting->activities()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            MeetingActivityResource::collection($paginator->getCollection())->resolve(),
            'Meeting activity retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }
}
