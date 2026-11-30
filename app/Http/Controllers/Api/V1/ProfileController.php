<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(new UserResource($user->loadProfile()));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        Gate::authorize('update', $user);

        $data = $request->validated();
        $userData = Arr::only($data, ['name', 'avatar_url', 'bio']);
        $profileData = Arr::except($data, ['name', 'avatar_url', 'bio']);

        DB::transaction(function () use ($user, $userData, $profileData): void {
            if ($userData !== []) {
                $user->fill($userData)->save();
            }

            // Role is intentionally not updatable here, so a user cannot escalate privileges.
            if ($user->role === UserRole::Entrepreneur && $profileData !== []) {
                $user->entrepreneurProfile()->updateOrCreate([], $profileData);
            }

            if ($user->role === UserRole::Investor && $profileData !== []) {
                $user->investorProfile()->updateOrCreate([], $profileData);
            }
        });

        return ApiResponse::success(
            new UserResource($user->fresh()->loadProfile()),
            'Profile updated successfully.',
        );
    }
}
