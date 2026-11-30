<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    use RespondsWithPagination;

    public function users(Request $request): JsonResponse
    {
        $paginator = User::query()
            ->with(['entrepreneurProfile', 'investorProfile'])
            ->orderBy('id')
            ->paginate(20);

        return ApiResponse::success(
            UserResource::collection($paginator->getCollection())->resolve(),
            'Users retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }
}
