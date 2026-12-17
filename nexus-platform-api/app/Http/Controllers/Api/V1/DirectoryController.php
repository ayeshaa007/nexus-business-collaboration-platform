<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectoryController extends Controller
{
    use RespondsWithPagination;

    public function entrepreneurs(Request $request): JsonResponse
    {
        $paginator = User::query()
            ->where('role', UserRole::Entrepreneur)
            ->with('entrepreneurProfile')
            ->orderBy('name')
            ->paginate(20);

        return ApiResponse::success(
            UserResource::collection($paginator->getCollection())->resolve(),
            'Entrepreneurs retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function investors(Request $request): JsonResponse
    {
        $paginator = User::query()
            ->where('role', UserRole::Investor)
            ->with('investorProfile')
            ->orderBy('name')
            ->paginate(20);

        return ApiResponse::success(
            UserResource::collection($paginator->getCollection())->resolve(),
            'Investors retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }
}
