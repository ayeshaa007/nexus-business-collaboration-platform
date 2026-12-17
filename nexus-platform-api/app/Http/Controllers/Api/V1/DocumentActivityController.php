<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentActivityResource;
use App\Http\Responses\ApiResponse;
use App\Models\Document;
use App\Models\DocumentActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DocumentActivityController extends Controller
{
    use RespondsWithPagination;

    public function index(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('viewActivity', $document);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $viewer */
        $viewer = $request->user();
        $isOwner = $document->isOwnedBy($viewer);

        $paginator = $document->activityLogs()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        $paginator->getCollection()->each(
            fn (DocumentActivityLog $log) => $log->setAttribute('viewer_is_owner', $isOwner),
        );

        return ApiResponse::success(
            DocumentActivityResource::collection($paginator->getCollection())->resolve(),
            'Document activity retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }
}
