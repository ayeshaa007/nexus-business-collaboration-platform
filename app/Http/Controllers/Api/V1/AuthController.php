<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $role = UserRole::from($data['role']);

        $user = DB::transaction(function () use ($data, $role): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $role,
            ]);

            $user->createRoleProfile();

            return $user;
        });

        $this->establishSession($request, $user);

        return ApiResponse::success(
            new UserResource($user->loadProfile()),
            'Account created successfully.',
            201,
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        // Hash::check runs even conceptually in constant-ish time; avoid revealing which field failed.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return ApiResponse::error('The provided credentials are incorrect.', 422);
        }

        // The frontend-selected role is never trusted: it must match the persisted role.
        if ($user->role->value !== $data['role']) {
            return ApiResponse::error('The selected account type does not match this account.', 422);
        }

        $this->establishSession($request, $user);

        return ApiResponse::success(
            new UserResource($user->loadProfile()),
            'Signed in successfully.',
        );
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(new UserResource($user->loadProfile()));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        // The auth:sanctum middleware switches the default guard for this request;
        // forget cached guards so the current request also reflects the logout.
        Auth::forgetGuards();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(null, 'Signed out successfully.');
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        // Always return the same response so callers cannot enumerate accounts.
        Password::sendResetLink(['email' => $request->validated('email')]);

        return ApiResponse::success(
            null,
            'If an account exists for that email address, a password reset link has been sent.',
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponse::error('This password reset link is invalid or has expired.', 422);
        }

        return ApiResponse::success(null, 'Password reset successfully. You can now sign in.');
    }

    private function establishSession(Request $request, User $user): void
    {
        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
    }
}
