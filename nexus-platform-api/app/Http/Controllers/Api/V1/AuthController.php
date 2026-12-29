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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class AuthController extends Controller
{
    /**
     * A valid bcrypt hash used only to keep the work done for unknown accounts
     * comparable to the work done for a real account with a wrong password.
     * The plaintext is irrelevant and never matches a submitted password.
     */
    private const DUMMY_PASSWORD_HASH = '$2y$12$zNDQfN6vBLj.UCsMxiWW0eDhIitQ.udIGYVB7SXPhY7ch9zpx33wG';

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

        $token = $user->createToken('nexus-auth-token')->plainTextToken;

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            // Never lose a successfully created account because the mail
            // transport is unavailable; the user can request a resend later.
            report($exception);
        }

        return ApiResponse::success(
            [
                // The account is not logged into a cookie session, but the
                // response is still the user's own profile, so expose email.
                'user' => (new UserResource($user->loadProfile()))->forViewer($user),
                'token' => $token,
                'tokenType' => 'Bearer',
            ],
            'Account created successfully. Please verify your email address.',
            201,
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        // Always perform a full password hash comparison, even when the email
        // does not exist. Comparing against a pre-computed dummy hash removes
        // the obvious short-circuit that made registered addresses measurable
        // by response timing. This is not a claim of mathematically constant
        // time, only the removal of the enumeration shortcut.
        $passwordHash = $user?->password ?? self::DUMMY_PASSWORD_HASH;
        $passwordMatches = Hash::check($data['password'], $passwordHash);

        if (! $user || ! $passwordMatches) {
            return ApiResponse::error('The provided credentials are incorrect.', 422);
        }

        // The frontend-selected role is never trusted: it must match the persisted role.
        if ($user->role->value !== $data['role']) {
            return ApiResponse::error('The selected account type does not match this account.', 422);
        }

        $token = $user->createToken('nexus-auth-token')->plainTextToken;

        return ApiResponse::success(
            [
                // There is no cookie session, but the signed-in user should
                // still see their own email address in the returned profile.
                'user' => (new UserResource($user->loadProfile()))->forViewer($user),
                'token' => $token,
                'tokenType' => 'Bearer',
            ],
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
        $token = $request->user()?->currentAccessToken();

        // Requests authenticated with a real bearer token carry a
        // PersonalAccessToken; transient/session tokens have nothing to revoke.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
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
}
