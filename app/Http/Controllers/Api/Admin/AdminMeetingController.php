<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Traits\BranchFilterable;
use App\Models\Customer;
use App\Models\CustomerMeeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminMeetingController extends Controller
{
    use BranchFilterable;

    public function index(Request $request, string $customerId): JsonResponse
    {
        Customer::where('customer_id', $customerId)->firstOrFail();

        $meetings = CustomerMeeting::where('customer_id', $customerId)
            ->orderBy('meeting_round')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $meetings,
        ]);
    }

    public function update(Request $request, string $customerId, int $meetingId): JsonResponse
    {
        $meeting = CustomerMeeting::where('customer_id', $customerId)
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

    public function exportExcel(Request $request): JsonResponse
    {
        $query = CustomerMeeting::with(['customer:customer_id,name,phone,telecom,address,acquisition_channel,monthly_premium', 'agent:agent_id,name']);

        $branchId = $this->resolveBranchId($request);
        if ($branchId) {
            $query->whereHas('agent', function ($q) use ($branchId) {
                $q->whereHas('branches', function ($bq) use ($branchId) {
                    $bq->where('branch.branch_id', $branchId);
                });
            });
        }

        if ($request->filled('agent_id')) {
            $query->where('agent_id', $request->input('agent_id'));
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        $meetings = $query->orderBy('customer_id')->orderBy('meeting_round')->get();

        $formatDt = fn ($v) => $v ? date('Y-m-d H:i', strtotime($v)) : '';

        $rows = $meetings->map(function ($m) use ($formatDt) {
            return [
                'customer_name' => $m->customer?->name ?? '-',
                'phone' => $m->customer?->phone ?? '-',
                'telecom' => $m->customer?->telecom ?? '-',
                'address' => $m->customer?->address ?? '-',
                'acquisition_channel' => $m->customer?->acquisition_channel ?? '-',
                'monthly_premium' => $m->customer?->monthly_premium,
                'agent_name' => $m->agent?->name ?? '-',
                'meeting_round' => $m->meeting_round . '차',
                'meeting_datetime' => $formatDt($m->meeting_datetime),
                'meeting_place' => $m->meeting_place,
                'companion' => $m->companion,
                'insurance_check_agreed' => $m->insurance_check_agreed ? 'O' : 'X',
                'existing_premium' => $m->existing_premium,
                'customer_needs' => $m->customer_needs,
                'analysis_requested' => $m->analysis_requested ? 'O' : 'X',
                'expected_amount' => $m->expected_amount,
                'analysis_completed' => $m->analysis_completed ? 'O' : 'X',
                'proposed_company' => $m->proposed_company,
                'proposed_premium' => $m->proposed_premium,
                'customer_reaction' => $m->customer_reaction,
                'rejection_reason' => $m->rejection_reason,
                'final_proposed_premium' => $m->final_proposed_premium,
                'intent_to_join' => $m->intent_to_join ? 'O' : 'X',
                'underwriting_started' => $m->underwriting_started ? 'O' : 'X',
                'contract_amount' => $m->contract_amount,
                'non_contract_reason' => $m->non_contract_reason,
                'final_contract_amount' => $m->final_contract_amount,
                'policy_delivered' => $m->policy_delivered ? 'O' : 'X',
                'family_additional' => $m->family_additional,
                'referral_secured' => $m->referral_secured,
                'followup_schedule' => $formatDt($m->followup_schedule),
                'final_result' => $m->final_result,
                'next_meeting_date' => $formatDt($m->next_meeting_date),
                'notes' => $m->notes,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }
}
