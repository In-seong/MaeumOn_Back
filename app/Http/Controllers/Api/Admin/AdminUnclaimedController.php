<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\UnclaimedResult;
use App\Models\UnclaimedSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUnclaimedController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = UnclaimedSession::with(['agent:agent_id,name'])
            ->withCount('results');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('agent_id')) {
            $query->where('agent_id', $request->agent_id);
        }

        if ($request->has('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $sortField = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');

        if (in_array($sortField, ['created_at', 'customer_name', 'total_unclaimed_amount', 'status'])) {
            $query->orderBy($sortField, $sortDirection === 'asc' ? 'asc' : 'desc');
        }

        $perPage = min(max((int) $request->get('per_page', 15), 1), 100);

        return response()->json([
            'success' => true,
            'data' => $query->paginate($perPage),
        ]);
    }

    public function show(int $sessionId): JsonResponse
    {
        $session = UnclaimedSession::with([
            'agent:agent_id,name',
            'results',
            'consents.template:consent_template_id,title,consent_type',
        ])->find($sessionId);

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => '세션을 찾을 수 없습니다.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $session,
        ]);
    }

    public function assignAgent(Request $request, int $sessionId): JsonResponse
    {
        $request->validate([
            'agent_id' => 'required|string|exists:agent,agent_id',
        ]);

        $session = UnclaimedSession::find($sessionId);
        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => '세션을 찾을 수 없습니다.',
            ], 404);
        }

        $session->update(['agent_id' => $request->agent_id]);

        return response()->json([
            'success' => true,
            'data' => $session->fresh()->load('agent:agent_id,name'),
            'message' => '담당 설계사가 변경되었습니다.',
        ]);
    }

    public function updateResultStatus(Request $request, int $resultId): JsonResponse
    {
        $request->validate([
            'claim_status' => 'required|string|in:unclaimed,claiming,claimed,not_applicable',
            'claim_id' => 'nullable|integer|exists:insurance_claim,claim_id',
            'notes' => 'nullable|string|max:1000',
        ]);

        $result = UnclaimedResult::find($resultId);
        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => '결과를 찾을 수 없습니다.',
            ], 404);
        }

        $result->update($request->only(['claim_status', 'claim_id', 'notes']));

        return response()->json([
            'success' => true,
            'data' => $result->fresh(),
            'message' => '상태가 변경되었습니다.',
        ]);
    }

    public function destroy(int $sessionId): JsonResponse
    {
        $session = UnclaimedSession::find($sessionId);
        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => '세션을 찾을 수 없습니다.',
            ], 404);
        }

        $session->results()->delete();
        $session->consents()->delete();
        $session->delete();

        return response()->json([
            'success' => true,
            'message' => '숨은보험금 세션이 삭제되었습니다.',
        ]);
    }

    public function statistics(): JsonResponse
    {
        $total = UnclaimedSession::count();

        $byStatus = UnclaimedSession::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $totalUnclaimedAmount = UnclaimedSession::where('status', 'completed')
            ->sum('total_unclaimed_amount');

        $completedSessions = UnclaimedSession::where('status', 'completed')->count();

        return response()->json([
            'success' => true,
            'data' => [
                'total_sessions' => $total,
                'by_status' => $byStatus,
                'total_unclaimed_amount' => (float) $totalUnclaimedAmount,
                'completed_sessions' => $completedSessions,
            ],
        ]);
    }
}
