<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\ApiInfoController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CollaborationRequestController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DealActivityController;
use App\Http\Controllers\Api\V1\DealController;
use App\Http\Controllers\Api\V1\DealDocumentController;
use App\Http\Controllers\Api\V1\DealEscrowController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\DocumentActivityController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\DocumentShareController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeetingActivityController;
use App\Http\Controllers\Api\V1\MeetingController;
use App\Http\Controllers\Api\V1\MeetingInvitationController;
use App\Http\Controllers\Api\V1\MeetingParticipantController;
use App\Http\Controllers\Api\V1\MeetingRoomController;
use App\Http\Controllers\Api\V1\MeetingRoomSessionController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/', ApiInfoController::class)->name('info');
    Route::get('/health', HealthController::class)->name('health');

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:10,1')
            ->name('register');
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:login')
            ->name('login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:password-reset')
            ->name('password.email');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:password-reset')
            ->name('password.reset');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
                ->middleware(['signed', 'throttle:email-verification'])
                ->name('email.verify');
            Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
                ->middleware('throttle:email-verification')
                ->name('email.resend');

            Route::get('me', [AuthController::class, 'me'])->name('me');
            Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        });
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::match(['put', 'patch'], 'profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/{user:public_id}', [UserController::class, 'show'])->name('users.show');

        Route::get('collaboration-requests', [CollaborationRequestController::class, 'index'])
            ->name('collaboration-requests.index');
        Route::post('collaboration-requests', [CollaborationRequestController::class, 'store'])
            ->middleware('verified')
            ->name('collaboration-requests.store');
        Route::patch('collaboration-requests/{collaborationRequest:public_id}', [CollaborationRequestController::class, 'update'])
            ->middleware('verified')
            ->name('collaboration-requests.update');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->name('notifications.read-all');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->name('notifications.read');

        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::post('conversations', [ConversationController::class, 'store'])
            ->middleware('verified')
            ->name('conversations.store');
        Route::get('conversations/{conversation:public_id}', [ConversationController::class, 'show'])
            ->name('conversations.show');
        Route::patch('conversations/{conversation:public_id}/read', [ConversationController::class, 'markRead'])
            ->name('conversations.read');
        Route::get('conversations/{conversation:public_id}/messages', [MessageController::class, 'index'])
            ->name('conversations.messages.index');
        Route::post('conversations/{conversation:public_id}/messages', [MessageController::class, 'store'])
            ->middleware('verified')
            ->name('conversations.messages.store');

        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])
            ->middleware('verified')
            ->name('documents.store');
        Route::get('documents/{document:public_id}', [DocumentController::class, 'show'])
            ->name('documents.show');
        Route::get('documents/{document:public_id}/download', [DocumentController::class, 'download'])
            ->name('documents.download');
        Route::delete('documents/{document:public_id}', [DocumentController::class, 'destroy'])
            ->middleware('verified')
            ->name('documents.destroy');

        Route::get('documents/{document:public_id}/shares', [DocumentShareController::class, 'index'])
            ->name('documents.shares.index');
        Route::post('documents/{document:public_id}/shares', [DocumentShareController::class, 'store'])
            ->middleware('verified')
            ->name('documents.shares.store');
        Route::delete('documents/{document:public_id}/shares/{share:public_id}', [DocumentShareController::class, 'destroy'])
            ->middleware('verified')
            ->name('documents.shares.destroy');

        Route::get('documents/{document:public_id}/activity', [DocumentActivityController::class, 'index'])
            ->name('documents.activity.index');

        Route::get('deals', [DealController::class, 'index'])->name('deals.index');
        Route::post('deals', [DealController::class, 'store'])
            ->middleware('verified')
            ->name('deals.store');
        Route::get('deals/{deal:public_id}', [DealController::class, 'show'])->name('deals.show');
        Route::patch('deals/{deal:public_id}', [DealController::class, 'update'])
            ->middleware('verified')
            ->name('deals.update');
        Route::patch('deals/{deal:public_id}/status', [DealController::class, 'transition'])
            ->middleware('verified')
            ->name('deals.status');
        Route::get('deals/{deal:public_id}/activity', [DealActivityController::class, 'index'])
            ->name('deals.activity.index');
        Route::get('deals/{deal:public_id}/documents', [DealDocumentController::class, 'index'])
            ->name('deals.documents.index');
        Route::post('deals/{deal:public_id}/documents', [DealDocumentController::class, 'store'])
            ->middleware('verified')
            ->name('deals.documents.store');
        Route::delete('deals/{deal:public_id}/documents/{document:public_id}', [DealDocumentController::class, 'destroy'])
            ->middleware('verified')
            ->name('deals.documents.destroy');

        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::post('meetings', [MeetingController::class, 'store'])
            ->middleware('verified')
            ->name('meetings.store');
        Route::get('meetings/{meeting:public_id}', [MeetingController::class, 'show'])->name('meetings.show');
        Route::patch('meetings/{meeting:public_id}', [MeetingController::class, 'update'])
            ->middleware('verified')
            ->name('meetings.update');
        Route::patch('meetings/{meeting:public_id}/cancel', [MeetingController::class, 'cancel'])
            ->middleware('verified')
            ->name('meetings.cancel');
        Route::patch('meetings/{meeting:public_id}/complete', [MeetingController::class, 'complete'])
            ->middleware('verified')
            ->name('meetings.complete');
        Route::get('meetings/{meeting:public_id}/participants', [MeetingParticipantController::class, 'index'])
            ->name('meetings.participants.index');
        Route::post('meetings/{meeting:public_id}/participants', [MeetingParticipantController::class, 'store'])
            ->middleware('verified')
            ->name('meetings.participants.store');
        Route::delete('meetings/{meeting:public_id}/participants/{user:public_id}', [MeetingParticipantController::class, 'destroy'])
            ->middleware('verified')
            ->name('meetings.participants.destroy');
        Route::get('meetings/{meeting:public_id}/activity', [MeetingActivityController::class, 'index'])
            ->name('meetings.activity.index');
        Route::get('meetings/{meeting:public_id}/room', [MeetingRoomController::class, 'show'])
            ->name('meetings.room.show');
        Route::post('meetings/{meeting:public_id}/room/start', [MeetingRoomController::class, 'start'])
            ->middleware('verified')
            ->name('meetings.room.start');
        Route::post('meetings/{meeting:public_id}/room/join', [MeetingRoomController::class, 'join'])
            ->middleware('verified')
            ->name('meetings.room.join');

        Route::prefix('meeting-rooms/{room:public_id}')
            ->middleware('verified')
            ->name('meeting-rooms.')
            ->group(function (): void {
                Route::post('heartbeat', [MeetingRoomSessionController::class, 'heartbeat'])
                    ->middleware('throttle:presence')
                    ->name('heartbeat');
                Route::post('leave', [MeetingRoomSessionController::class, 'leave'])
                    ->middleware('throttle:presence')
                    ->name('leave');
                Route::post('end', [MeetingRoomSessionController::class, 'end'])
                    ->middleware('throttle:presence')
                    ->name('end');
                Route::get('signals', [MeetingRoomSessionController::class, 'signals'])
                    ->middleware('throttle:signalling')
                    ->name('signals.index');
                Route::post('signals', [MeetingRoomSessionController::class, 'storeSignal'])
                    ->middleware('throttle:signalling')
                    ->name('signals.store');
            });
        Route::get('meeting-invitations', [MeetingInvitationController::class, 'index'])
            ->name('meeting-invitations.index');
        Route::patch('meetings/{meeting:public_id}/invitation', [MeetingInvitationController::class, 'respond'])
            ->middleware('verified')
            ->name('meetings.invitation.respond');

        Route::get('wallet', [WalletController::class, 'show'])->name('wallet.show');
        Route::get('wallet/transactions', [WalletController::class, 'transactions'])
            ->name('wallet.transactions.index');
        Route::post('wallet/deposits', [WalletController::class, 'deposit'])
            ->middleware('verified')
            ->name('wallet.deposits.store');
        Route::post('wallet/withdrawals', [WalletController::class, 'withdraw'])
            ->middleware('verified')
            ->name('wallet.withdrawals.store');

        Route::get('escrows', [DealEscrowController::class, 'index'])->name('escrows.index');
        Route::get('escrows/{escrow:public_id}', [DealEscrowController::class, 'show'])
            ->name('escrows.show');
        Route::get('escrows/{escrow:public_id}/activity', [DealEscrowController::class, 'activity'])
            ->name('escrows.activity.index');
        Route::post('escrows/{escrow:public_id}/fund', [DealEscrowController::class, 'fund'])
            ->middleware('verified')
            ->name('escrows.fund');
        Route::post('escrows/{escrow:public_id}/request-release', [DealEscrowController::class, 'requestRelease'])
            ->middleware('verified')
            ->name('escrows.request-release');
        Route::post('escrows/{escrow:public_id}/release', [DealEscrowController::class, 'release'])
            ->middleware('verified')
            ->name('escrows.release');
        Route::post('escrows/{escrow:public_id}/refund', [DealEscrowController::class, 'refund'])
            ->middleware('verified')
            ->name('escrows.refund');
        Route::post('escrows/{escrow:public_id}/cancel', [DealEscrowController::class, 'cancel'])
            ->middleware('verified')
            ->name('escrows.cancel');
        Route::post('deals/{deal:public_id}/escrow', [DealEscrowController::class, 'store'])
            ->middleware('verified')
            ->name('deals.escrow.store');
    });

    // Entrepreneurs browse investors; investors browse entrepreneurs.
    Route::middleware(['auth:sanctum', 'role:entrepreneur,admin'])->group(function (): void {
        Route::get('investors', [DirectoryController::class, 'investors'])->name('investors.index');
    });

    Route::middleware(['auth:sanctum', 'role:investor,admin'])->group(function (): void {
        Route::get('entrepreneurs', [DirectoryController::class, 'entrepreneurs'])->name('entrepreneurs.index');
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->group(function (): void {
        Route::get('admin/users', [AdminController::class, 'users'])->name('admin.users.index');
    });
});
