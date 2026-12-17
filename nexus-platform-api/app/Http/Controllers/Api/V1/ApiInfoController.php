<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ApiInfoController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'name' => config('app.name'),
            'api_version' => 'v1',
        ], 'API information.');
    }
}
