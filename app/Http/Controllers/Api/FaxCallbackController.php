<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FaxService;
use App\Services\TelnyxFaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FaxCallbackController extends Controller
{
    public function handleBizmoaCallback(Request $request, FaxService $faxService): Response
    {
        $faxService->handleCallback($request->all());

        return response('OK', 200);
    }

    public function handleTelnyxWebhook(Request $request, TelnyxFaxService $telnyxFaxService): JsonResponse
    {
        $telnyxFaxService->handleWebhook($request->all());

        return response()->json(['status' => 'ok']);
    }
}
