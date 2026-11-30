<?php

use App\Http\Controllers\Api\V1\ApiInfoController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/', ApiInfoController::class)->name('info');
    Route::get('/health', HealthController::class)->name('health');
});
