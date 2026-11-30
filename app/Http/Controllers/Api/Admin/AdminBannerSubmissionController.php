<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BannerSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBannerSubmissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = BannerSubmission::with([
            'partner:partner_id,name',
            'partnerBanner:partner_banner_id,title',
        ])->orderByDesc('created_at');

        if ($request->filled('partner_id')) {
            $query->where('partner_id', $request->partner_id);
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('agent_name', 'like', "%{$search}%")
                  ->orWhere('agent_phone', 'like', "%{$search}%");
            });
        }

        $submissions = $query->paginate($request->input('per_page', 20));

        return response()->json(['data' => $submissions]);
    }

    public function show(int $id): JsonResponse
    {
        $submission = BannerSubmission::with([
            'partner:partner_id,name',
            'partnerBanner:partner_banner_id,title',
            'agent:agent_id,name,phone',
        ])->findOrFail($id);

        return response()->json(['data' => $submission]);
    }
}
