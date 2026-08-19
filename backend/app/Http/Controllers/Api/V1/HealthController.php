<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\HealthCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

class HealthController extends Controller
{
    public function __invoke(HealthCheckService $health): JsonResponse
    {
        $result = $health->check();
        $status = $result['status'] === 'ok' ? 200 : 503;

        if ($status !== 200) {
            Log::channel('api')->critical('health.check_failed', [
                'checks' => $result['checks'],
            ]);
        }

        return response()->json([
            'status' => $result['status'],
            'service' => config('app.name'),
            'checks' => $result['checks'],
        ], $status);
    }
}
