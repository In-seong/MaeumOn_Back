<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\BannerSubmission;
use App\Models\PartnerBanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentPartnerBannerController extends Controller
{
    public function activeBanners(): JsonResponse
    {
        $banners = PartnerBanner::active()
            ->with('partner:partner_id,name,callback_phone')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $banners]);
    }

    public function submit(Request $request): JsonResponse
    {
        $request->validate([
            'partner_banner_id' => 'required|integer|exists:partner_banner,partner_banner_id',
            'agent_name' => 'required|string|max:50',
            'agent_phone' => 'required|string|max:20',
            'category' => 'required|in:교통사고,산재사고,상해,질병',
            'form_data' => 'required|array',
        ]);

        $banner = PartnerBanner::findOrFail($request->partner_banner_id);

        $account = $request->user();
        $agent = $account->agent;

        $submission = BannerSubmission::create([
            'partner_banner_id' => $banner->partner_banner_id,
            'partner_id' => $banner->partner_id,
            'agent_id' => $agent?->agent_id,
            'agent_name' => $request->agent_name,
            'agent_phone' => $request->agent_phone,
            'category' => $request->category,
            'form_data' => $request->form_data,
        ]);

        return response()->json([
            'data' => $submission,
            'callback_phone' => $banner->partner->callback_phone,
        ], 201);
    }
}
