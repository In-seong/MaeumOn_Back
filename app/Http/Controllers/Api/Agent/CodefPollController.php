<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class CodefPollController extends Controller
{
    /**
     * CODEF 비동기 요청 결과 폴링
     * GET /api/agent/codef/poll/{requestId}
     */
    public function poll(string $requestId): JsonResponse
    {
        if (!preg_match('/^[a-f0-9\-]{36}$/', $requestId)) {
            return response()->json(['status' => 'invalid'], 400);
        }

        $cached = Cache::get("codef_async:{$requestId}");

        if (!$cached) {
            return response()->json(['status' => 'not_found'], 404);
        }

        if ($cached['status'] === 'completed') {
            Cache::forget("codef_async:{$requestId}");

            $result = $cached['result'];

            $statusCode = 200;
            if (!($result['success'] ?? false)) {
                $code = $result['code'] ?? 'ERROR';
                if ($code === 'CF-03002' || ($result['two_way'] ?? false) || str_starts_with($code, 'CF-')) {
                    $statusCode = 200;
                } elseif ($code === 'TIMEOUT') {
                    $statusCode = 200;
                }
            }

            $response = [
                'status' => 'completed',
                'result' => $result,
            ];

            return response()->json($response, $statusCode);
        }

        return response()->json(['status' => $cached['status'] ?? 'pending']);
    }
}
