<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerMeeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentMeetingController extends Controller
{
    public function index(Request $request, string $customerId): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        Customer::where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $meetings = CustomerMeeting::where('customer_id', $customerId)
            ->where('agent_id', $agentId)
            ->orderBy('meeting_round')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $meetings,
        ]);
    }

    public function store(Request $request, string $customerId): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        Customer::where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->firstOrFail();

        $validated = $request->validate([
            'meeting_round' => 'required|integer|min:1|max:4',
            'meeting_datetime' => 'nullable|date',
            'meeting_place' => 'nullable|string|max:200',
            'companion' => 'nullable|string|max:100',
            'insurance_check_agreed' => 'nullable|boolean',
            'existing_premium' => 'nullable|numeric',
            'customer_needs' => 'nullable|string',
            'analysis_requested' => 'nullable|boolean',
            'expected_amount' => 'nullable|numeric',
            'analysis_completed' => 'nullable|boolean',
            'proposal_attachment' => 'nullable|string|max:500',
            'proposed_company' => 'nullable|string|max:100',
            'proposed_premium' => 'nullable|numeric',
            'customer_reaction' => 'nullable|string',
            'rejection_reason' => 'nullable|string|max:500',
            'final_proposed_premium' => 'nullable|numeric',
            'intent_to_join' => 'nullable|boolean',
            'underwriting_started' => 'nullable|boolean',
            'contract_amount' => 'nullable|numeric',
            'non_contract_reason' => 'nullable|string|max:500',
            'final_contract_amount' => 'nullable|numeric',
            'policy_delivered' => 'nullable|boolean',
            'family_additional' => 'nullable|string|max:500',
            'referral_secured' => 'nullable|string|max:500',
            'followup_schedule' => 'nullable|date',
            'final_result' => 'nullable|string|max:500',
            'next_meeting_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $existing = CustomerMeeting::where('customer_id', $customerId)
            ->where('agent_id', $agentId)
            ->where('meeting_round', $validated['meeting_round'])
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => "{$validated['meeting_round']}차 미팅 기록이 이미 존재합니다. 수정을 이용해주세요.",
            ], 422);
        }

        $meeting = CustomerMeeting::create(array_merge($validated, [
            'customer_id' => $customerId,
            'agent_id' => $agentId,
        ]));

        return response()->json([
            'success' => true,
            'data' => $meeting,
            'message' => "{$validated['meeting_round']}차 미팅이 등록되었습니다.",
        ], 201);
    }

    public function update(Request $request, string $customerId, int $meetingId): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $meeting = CustomerMeeting::where('customer_id', $customerId)
            ->where('agent_id', $agentId)
            ->where('meeting_id', $meetingId)
            ->firstOrFail();

        $validated = $request->validate([
            'meeting_datetime' => 'nullable|date',
            'meeting_place' => 'nullable|string|max:200',
            'companion' => 'nullable|string|max:100',
            'insurance_check_agreed' => 'nullable|boolean',
            'existing_premium' => 'nullable|numeric',
            'customer_needs' => 'nullable|string',
            'analysis_requested' => 'nullable|boolean',
            'expected_amount' => 'nullable|numeric',
            'analysis_completed' => 'nullable|boolean',
            'proposal_attachment' => 'nullable|string|max:500',
            'proposed_company' => 'nullable|string|max:100',
            'proposed_premium' => 'nullable|numeric',
            'customer_reaction' => 'nullable|string',
            'rejection_reason' => 'nullable|string|max:500',
            'final_proposed_premium' => 'nullable|numeric',
            'intent_to_join' => 'nullable|boolean',
            'underwriting_started' => 'nullable|boolean',
            'contract_amount' => 'nullable|numeric',
            'non_contract_reason' => 'nullable|string|max:500',
            'final_contract_amount' => 'nullable|numeric',
            'policy_delivered' => 'nullable|boolean',
            'family_additional' => 'nullable|string|max:500',
            'referral_secured' => 'nullable|string|max:500',
            'followup_schedule' => 'nullable|date',
            'final_result' => 'nullable|string|max:500',
            'next_meeting_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $meeting->update($validated);

        return response()->json([
            'success' => true,
            'data' => $meeting->fresh(),
            'message' => "{$meeting->meeting_round}차 미팅이 수정되었습니다.",
        ]);
    }

    public function destroy(Request $request, string $customerId, int $meetingId): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $meeting = CustomerMeeting::where('customer_id', $customerId)
            ->where('agent_id', $agentId)
            ->where('meeting_id', $meetingId)
            ->firstOrFail();

        $round = $meeting->meeting_round;
        $meeting->delete();

        return response()->json([
            'success' => true,
            'message' => "{$round}차 미팅 기록이 삭제되었습니다.",
        ]);
    }
}
