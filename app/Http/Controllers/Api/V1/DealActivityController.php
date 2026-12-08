<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\DealActivityResource;
use App\Http\Responses\ApiResponse;
use App\Models\Deal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DealActivityController extends Controller
{
    use RespondsWithPagination;

    public function index(Request $request, Deal $deal): JsonResponse
    {
        Gate::authorize('viewActivity', $deal);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $deal->activities()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            DealActivityResource::collection($paginator->getCollection())->resolve(),
            'Deal activity retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }
}
