<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BannerSubmission;
use App\Models\Partner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBannerSubmissionController extends Controller
{
    private function getPartnerIdForPartnerRole(Request $request): ?int
    {
        $admin = $request->user()->admin;
        if (!$admin || !$admin->isPartner()) return null;
        $partner = Partner::where('account_id', $request->user()->account_id)->first();
        return $partner?->partner_id;
    }

    public function index(Request $request): JsonResponse
    {
        $query = BannerSubmission::with([
            'partner:partner_id,name',
            'partnerBanner:partner_banner_id,title',
        ])->orderByDesc('created_at');

        $partnerId = $this->getPartnerIdForPartnerRole($request);
        if ($partnerId !== null) {
            $query->where('partner_id', $partnerId);
        } elseif ($request->filled('partner_id')) {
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

    public function show(Request $request, int $id): JsonResponse
    {
        $submission = BannerSubmission::with([
            'partner:partner_id,name',
            'partnerBanner:partner_banner_id,title',
            'agent:agent_id,name,phone',
        ])->findOrFail($id);

        $partnerId = $this->getPartnerIdForPartnerRole($request);
        if ($partnerId !== null && $submission->partner_id !== $partnerId) {
            return response()->json(['message' => '권한이 없습니다.'], 403);
        }

        return response()->json(['data' => $submission]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $submission = BannerSubmission::findOrFail($id);

        $partnerId = $this->getPartnerIdForPartnerRole($request);
        if ($partnerId !== null && $submission->partner_id !== $partnerId) {
            return response()->json(['message' => '권한이 없습니다.'], 403);
        }

        $submission->delete();

        return response()->json(['message' => '삭제되었습니다.']);
    }
}
