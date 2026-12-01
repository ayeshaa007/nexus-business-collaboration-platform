<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\ApiInfoController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CollaborationRequestController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/', ApiInfoController::class)->name('info');
    Route::get('/health', HealthController::class)->name('health');

    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:10,1')
            ->name('register');
        Route::post('login', [AuthController::class, 'login'])
            ->middleware('throttle:auth')
            ->name('login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:auth')
            ->name('password.email');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:auth')
            ->name('password.reset');

        Route::middleware('auth:sanctum')->group(function (): void {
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
            ->name('collaboration-requests.store');
        Route::patch('collaboration-requests/{collaborationRequest:public_id}', [CollaborationRequestController::class, 'update'])
            ->name('collaboration-requests.update');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->name('notifications.read-all');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->name('notifications.read');

        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::post('conversations', [ConversationController::class, 'store'])->name('conversations.store');
        Route::get('conversations/{conversation:public_id}', [ConversationController::class, 'show'])
            ->name('conversations.show');
        Route::patch('conversations/{conversation:public_id}/read', [ConversationController::class, 'markRead'])
            ->name('conversations.read');
        Route::get('conversations/{conversation:public_id}/messages', [MessageController::class, 'index'])
            ->name('conversations.messages.index');
        Route::post('conversations/{conversation:public_id}/messages', [MessageController::class, 'store'])
            ->name('conversations.messages.store');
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
