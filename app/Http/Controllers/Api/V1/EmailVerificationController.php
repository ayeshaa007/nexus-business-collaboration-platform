<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * Verify the authenticated user's email from a signed link.
     *
     * The EmailVerificationRequest performs the ownership checks: the route
     * id must match the authenticated user and the hash must match that
     * user's current email address. The signature and authentication
     * middleware run before this method.
     */
    public function verify(EmailVerificationRequest $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return ApiResponse::success(
                ['verified' => true],
                'Email address is already verified.',
            );
        }

        $request->fulfill();

        return ApiResponse::success(
            ['verified' => true],
            'Email address verified successfully.',
        );
    }

    /**
     * Send a fresh signed verification link to the authenticated user.
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::success(
                ['verified' => true],
                'Email address is already verified.',
            );
        }

        $user->sendEmailVerificationNotification();

        return ApiResponse::success(
            ['verified' => false],
            'Verification email sent.',
        );
    }
}
