<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Traits\BranchFilterable;
use App\Models\Agent;
use App\Models\AssignmentLog;
use App\Models\ClaimRequest;
use App\Models\CorporateInquiry;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\PartnerHospital;
use App\Services\FcmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AdminClaimRequestController extends Controller
{
    use BranchFilterable;
    /**
     * 관리자가 직접 청구 신청 등록
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'phone' => 'required|string|max:20',
            'hospital_id' => 'nullable|integer|exists:partner_hospital,hospital_id',
            'memo' => 'nullable|string|max:2000',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|max:51200',
            'agent_id' => 'nullable|string|exists:agent,agent_id',
            'source_type' => 'nullable|in:resident,distribution',
        ]);

        $agentId = $validated['agent_id'] ?? null;

        $claimRequest = ClaimRequest::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'hospital_id' => $validated['hospital_id'] ?? null,
            'memo' => $validated['memo'] ?? null,
            'status' => $agentId ? 'assigned' : 'pending',
            'source_type' => $validated['source_type'] ?? 'resident',
            'assigned_agent_id' => $agentId,
        ]);

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $path = Storage::disk('s3')->put(
                    'claim-requests/' . $claimRequest->request_id,
                    $file
                );

                $claimRequest->files()->create([
                    'file_url' => $path,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $file->getSize(),
                ]);
            }
        }

        $claimRequest->load('files', 'assignedAgent', 'hospital');

        if ($agentId) {
            $this->notifyAgentClaimAssigned($agentId, $validated['name'], 1, $claimRequest->request_id);
        }

        return response()->json([
            'success' => true,
            'data' => $claimRequest,
            'message' => '청구 신청이 등록되었습니다.',
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = ClaimRequest::with('files', 'assignedAgent', 'hospital');

        $branchId = $this->resolveBranchId($request);
        $this->applyAgentBranchFilter($query, $branchId, 'assignedAgent.branches');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // 정렬
        $sortField = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');

        if (in_array($sortField, ['created_at', 'status'])) {
            $query->orderBy($sortField, $sortDirection === 'asc' ? 'asc' : 'desc');
        }

        $requests = $query->paginate($request->input('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $requests,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $claimRequest = ClaimRequest::with('files', 'assignedAgent', 'hospital', 'linkedClaim')
            ->findOrFail($id);

        $matchedAgent = null;
        if ($claimRequest->phone) {
            $customer = \App\Models\Customer::with('agent:agent_id,name')
                ->where('phone', preg_replace('/\D/', '', $claimRequest->phone))
                ->first();
            if ($customer?->agent) {
                $matchedAgent = [
                    'agent_id' => $customer->agent->agent_id,
                    'name' => $customer->agent->name,
                ];
            }
        }

        $data = $claimRequest->toArray();
        $data['matched_agent'] = $matchedAgent;

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * 설계사 배정
     */
    public function assign(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'agent_id' => 'required|string|exists:agent,agent_id',
        ]);

        $claimRequest = ClaimRequest::findOrFail($id);
        $claimRequest->update([
            'assigned_agent_id' => $validated['agent_id'],
            'status' => 'assigned',
        ]);

        $claimRequest->load('assignedAgent');

        $this->notifyAgentClaimAssigned($validated['agent_id'], $claimRequest->name, 1, $claimRequest->request_id);

        return response()->json([
            'success' => true,
            'data' => $claimRequest,
            'message' => '설계사가 배정되었습니다.',
        ]);
    }

    /**
     * 청구신청 대량 배정
     */
    public function bulkAssign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'request_ids' => 'required|array|min:1',
            'request_ids.*' => 'required|integer',
            'agent_id' => 'required|string|exists:agent,agent_id',
        ]);

        $agentId = $validated['agent_id'];
        $assignedCount = 0;

        foreach ($validated['request_ids'] as $requestId) {
            $claimRequest = ClaimRequest::where('request_id', $requestId)
                ->where('status', 'pending')
                ->first();

            if ($claimRequest) {
                $claimRequest->update([
                    'assigned_agent_id' => $agentId,
                    'status' => 'assigned',
                ]);
                $assignedCount++;
            }
        }

        if ($assignedCount > 0) {
            $this->notifyAgentClaimAssigned($agentId, null, $assignedCount);
        }

        return response()->json([
            'success' => true,
            'data' => ['assigned_count' => $assignedCount],
            'message' => "{$assignedCount}건의 청구신청이 배정되었습니다.",
        ]);
    }

    /**
     * 상주/배분 DB 배정 통계
     */
    public function statistics(Request $request): JsonResponse
    {
        $hospitalId = $request->input('hospital_id');
        $dbType = $request->input('db_type');

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        if ($dateFrom && $dateTo) {
            $startDate = Carbon::parse($dateFrom)->startOfDay();
            $endDate = Carbon::parse($dateTo)->endOfDay();
        } else {
            $period = $request->input('period', 'month');
            $now = Carbon::now();
            $startDate = match ($period) {
                'day' => $now->copy()->startOfDay(),
                'week' => $now->copy()->startOfWeek(),
                default => $now->copy()->startOfMonth(),
            };
            $endDate = Carbon::now()->endOfDay();
        }

        $branchId = $this->resolveBranchId($request);
        $grouped = [];

        if ($dbType !== 'corporate') {
            $query = ClaimRequest::query()
                ->select(
                    'assigned_agent_id',
                    'source_type',
                    DB::raw('COUNT(*) as count')
                )
                ->whereNotNull('assigned_agent_id')
                ->whereBetween('created_at', [$startDate, $endDate]);

            $this->applyAgentBranchFilter($query, $branchId, 'assignedAgent.branches');

            if ($hospitalId) {
                $query->where('hospital_id', $hospitalId);
            }

            if ($dbType && in_array($dbType, ['resident', 'distribution'])) {
                $query->where('source_type', $dbType);
            }

            $stats = $query
                ->groupBy('assigned_agent_id', 'source_type')
                ->get();

            $agentIds = $stats->pluck('assigned_agent_id')->unique();
            $agents = Agent::withTrashed()->whereIn('agent_id', $agentIds)
                ->select('agent_id', 'name', 'is_active', 'deleted_at')
                ->get()
                ->keyBy('agent_id');

            foreach ($stats as $row) {
                $agentId = $row->assigned_agent_id;
                if (!isset($grouped[$agentId])) {
                    $agent = $agents->get($agentId);
                    $grouped[$agentId] = [
                        'agent_id' => $agentId,
                        'agent_name' => $this->agentDisplayName($agent),
                        'is_inactive' => $agent && ($agent->deleted_at || !$agent->is_active),
                        'resident' => 0,
                        'distribution' => 0,
                        'corporate' => 0,
                        'total' => 0,
                    ];
                }
                $grouped[$agentId][$row->source_type] = $row->count;
                $grouped[$agentId]['total'] += $row->count;
            }
        }

        if (!$hospitalId && (!$dbType || $dbType === 'corporate')) {
            $corporateQuery = CorporateInquiry::select('agent_id', DB::raw('COUNT(*) as count'))
                ->whereNotNull('agent_id')
                ->whereBetween('assigned_at', [$startDate, $endDate]);

            if ($branchId !== null) {
                $corporateQuery->whereHas('agent.branches', function ($q) use ($branchId) {
                    $q->where('branch.branch_id', $branchId);
                });
            }

            $corporateStats = $corporateQuery->groupBy('agent_id')->get();

            foreach ($corporateStats as $row) {
                $agentId = $row->agent_id;
                if (!isset($grouped[$agentId])) {
                    $agent = Agent::withTrashed()->where('agent_id', $agentId)->select('agent_id', 'name', 'is_active', 'deleted_at')->first();
                    $grouped[$agentId] = [
                        'agent_id' => $agentId,
                        'agent_name' => $this->agentDisplayName($agent),
                        'is_inactive' => $agent && ($agent->deleted_at || !$agent->is_active),
                        'resident' => 0,
                        'distribution' => 0,
                        'corporate' => 0,
                        'total' => 0,
                    ];
                }
                $grouped[$agentId]['corporate'] = $row->count;
                $grouped[$agentId]['total'] += $row->count;
            }
        }

        $logQuery = AssignmentLog::select('agent_id', 'action', DB::raw('COUNT(*) as count'))
            ->whereIn('action', ['recall', 'reject'])
            ->whereBetween('created_at', [$startDate, $endDate]);

        if ($branchId !== null) {
            $logQuery->whereExists(function ($sub) use ($branchId) {
                $sub->select(DB::raw(1))
                    ->from('agent_branch')
                    ->whereColumn('agent_branch.agent_id', 'assignment_log.agent_id')
                    ->where('agent_branch.branch_id', $branchId);
            });
        }

        $logCounts = $logQuery->groupBy('agent_id', 'action')->get();

        foreach ($logCounts as $row) {
            $agentId = $row->agent_id;
            if (!isset($grouped[$agentId])) {
                $agent = Agent::withTrashed()->where('agent_id', $agentId)->select('agent_id', 'name', 'is_active', 'deleted_at')->first();
                $grouped[$agentId] = [
                    'agent_id' => $agentId,
                    'agent_name' => $this->agentDisplayName($agent),
                    'is_inactive' => $agent && ($agent->deleted_at || !$agent->is_active),
                    'resident' => 0,
                    'distribution' => 0,
                    'corporate' => 0,
                    'recall' => 0,
                    'reject' => 0,
                    'total' => 0,
                ];
            }
            $grouped[$agentId][$row->action] = (int) $row->count;
        }

        foreach ($grouped as &$row) {
            if (!isset($row['recall'])) {
                $row['recall'] = 0;
            }
            if (!isset($row['reject'])) {
                $row['reject'] = 0;
            }
            $row['total'] = ($row['resident'] ?? 0) + ($row['distribution'] ?? 0) + ($row['corporate'] ?? 0) + ($row['reject'] ?? 0);
        }
        unset($row);

        $result = collect($grouped)->sortByDesc('total')->values();

        $totalResident = $result->sum('resident');
        $totalDistribution = $result->sum('distribution');
        $totalCorporate = $result->sum('corporate');
        $totalRecall = $result->sum('recall');
        $totalReject = $result->sum('reject');

        $hospitals = PartnerHospital::select('hospital_id', 'hospital_name', 'is_active')
            ->orderBy('hospital_name')
            ->get()
            ->map(function ($h) {
                if (!$h->is_active) {
                    $h->hospital_name = $h->hospital_name . ' (비활성)';
                }
                return $h;
            });

        $hospitalStats = [];
        if (!$hospitalId) {
            $hQuery = ClaimRequest::query()
                ->select(
                    'hospital_id',
                    'source_type',
                    DB::raw('COUNT(*) as count')
                )
                ->whereNotNull('assigned_agent_id')
                ->whereNotNull('hospital_id')
                ->whereBetween('created_at', [$startDate, $endDate]);

            $this->applyAgentBranchFilter($hQuery, $branchId, 'assignedAgent.branches');

            if ($dbType && in_array($dbType, ['resident', 'distribution'])) {
                $hQuery->where('source_type', $dbType);
            }

            $hStats = $hQuery->groupBy('hospital_id', 'source_type')->get();

            $hospitalMap = $hospitals->keyBy('hospital_id');
            $hGrouped = [];
            foreach ($hStats as $row) {
                $hId = $row->hospital_id;
                if (!isset($hGrouped[$hId])) {
                    $h = $hospitalMap->get($hId);
                    $hGrouped[$hId] = [
                        'hospital_id' => $hId,
                        'hospital_name' => $h?->hospital_name ?? '(알 수 없음)',
                        'resident' => 0,
                        'distribution' => 0,
                        'reject' => 0,
                        'total' => 0,
                    ];
                }
                $hGrouped[$hId][$row->source_type] = ($hGrouped[$hId][$row->source_type] ?? 0) + $row->count;
                $hGrouped[$hId]['total'] += $row->count;
            }

            $hRejectQuery = AssignmentLog::select('hospital_id', DB::raw('COUNT(*) as count'))
                ->where('action', 'reject')
                ->whereBetween('created_at', [$startDate, $endDate]);

            if ($branchId !== null) {
                $hRejectQuery->whereExists(function ($sub) use ($branchId) {
                    $sub->select(DB::raw(1))
                        ->from('agent_branch')
                        ->whereColumn('agent_branch.agent_id', 'assignment_log.agent_id')
                        ->where('agent_branch.branch_id', $branchId);
                });
            }

            $hRejectStats = $hRejectQuery->groupBy('hospital_id')->get();

            foreach ($hRejectStats as $row) {
                $hId = $row->hospital_id ?? 0;
                if (!isset($hGrouped[$hId])) {
                    $h = $hId ? $hospitalMap->get($hId) : null;
                    $hGrouped[$hId] = [
                        'hospital_id' => $hId ?: null,
                        'hospital_name' => $hId ? ($h?->hospital_name ?? '(알 수 없음)') : '(미분류)',
                        'resident' => 0,
                        'distribution' => 0,
                        'reject' => 0,
                        'total' => 0,
                    ];
                }
                $hGrouped[$hId]['reject'] = (int) $row->count;
                $hGrouped[$hId]['total'] += $row->count;
            }

            $hospitalStats = collect($hGrouped)->sortByDesc('total')->values();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'agents' => $result,
                'summary' => [
                    'total_resident' => $totalResident,
                    'total_distribution' => $totalDistribution,
                    'total_corporate' => $totalCorporate,
                    'total_recall' => $totalRecall,
                    'total_reject' => $totalReject,
                    'total' => $totalResident + $totalDistribution + $totalCorporate + $totalReject,
                ],
                'hospitals' => $hospitals,
                'hospital_stats' => $hospitalStats,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
        ]);
    }

    public function statisticsDetails(Request $request): JsonResponse
    {
        $agentId = $request->input('agent_id');
        $hospitalId = $request->input('hospital_id');
        $dbType = $request->input('db_type');

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        if ($dateFrom && $dateTo) {
            $startDate = Carbon::parse($dateFrom)->startOfDay();
            $endDate = Carbon::parse($dateTo)->endOfDay();
        } else {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->endOfDay();
        }

        if ($agentId) {
            $agent = Agent::where('agent_id', $agentId)->select('agent_id', 'name')->first();

            $allDetails = collect();

            if ($dbType !== 'corporate') {
                $claimQuery = ClaimRequest::with('hospital:hospital_id,hospital_name')
                    ->where('assigned_agent_id', $agentId)
                    ->whereBetween('created_at', [$startDate, $endDate]);

                if ($hospitalId) {
                    $claimQuery->where('hospital_id', $hospitalId);
                }

                if ($dbType && in_array($dbType, ['resident', 'distribution'])) {
                    $claimQuery->where('source_type', $dbType);
                }

                $claimRows = $claimQuery->orderByDesc('created_at')->get();

                $allDetails = $claimRows->map(fn ($row) => [
                    'customer_name' => $row->name,
                    'db_type' => $row->source_type,
                    'hospital_name' => $row->hospital?->hospital_name,
                    'rejection' => null,
                    'assigned_at' => $row->created_at?->format('Y-m-d H:i'),
                    'memo' => $row->memo,
                ]);

                $rejectLogs = AssignmentLog::where('agent_id', $agentId)
                    ->whereIn('action', ['reject', 'recall'])
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->get();

                foreach ($rejectLogs as $log) {
                    $customerName = null;
                    $sourceType = null;
                    $hospitalName = null;
                    $logHospitalId = $log->hospital_id;

                    if ($log->notes && preg_match('/request_id: (\d+)/', $log->notes, $m)) {
                        $cr = ClaimRequest::with('hospital:hospital_id,hospital_name')->find((int) $m[1]);
                        if ($cr) {
                            if ($hospitalId && $cr->hospital_id != $hospitalId) continue;
                            if ($dbType && in_array($dbType, ['resident', 'distribution']) && $cr->source_type !== $dbType) continue;
                            $customerName = $cr->name;
                            $sourceType = $cr->source_type;
                            $hospitalName = $cr->hospital?->hospital_name;
                        } else {
                            if ($hospitalId && $logHospitalId != $hospitalId) continue;
                            preg_match('/: (.+?) \(request_id/', $log->notes, $nm);
                            $customerName = $nm[1] ?? '(삭제된 청구)';
                            $sourceType = null;
                            if ($logHospitalId) {
                                $h = PartnerHospital::where('hospital_id', $logHospitalId)->first();
                                $hospitalName = $h?->hospital_name;
                            }
                        }
                    } elseif ($log->customer_id) {
                        $customer = Customer::where('customer_id', $log->customer_id)->first();
                        if (!$customer) continue;
                        if ($hospitalId && $logHospitalId != $hospitalId) continue;
                        $customerName = $customer->name;
                        $sourceType = 'distribution';
                        if ($logHospitalId) {
                            $h = PartnerHospital::where('hospital_id', $logHospitalId)->first();
                            $hospitalName = $h?->hospital_name;
                        }
                    } else {
                        if ($hospitalId) continue;
                        if ($log->notes && preg_match('/: (.+?) \(request_id/', $log->notes, $nm)) {
                            $customerName = $nm[1];
                        } else {
                            $customerName = '(반려 처리됨)';
                        }
                        $sourceType = null;
                    }

                    $allDetails->push([
                        'customer_name' => $customerName,
                        'db_type' => $sourceType,
                        'hospital_name' => $hospitalName,
                        'rejection' => $log->action === 'reject' ? '반려' : '회수',
                        'assigned_at' => $log->created_at?->format('Y-m-d H:i'),
                        'memo' => $log->reason,
                    ]);
                }
            }

            if (!$hospitalId && (!$dbType || $dbType === 'corporate')) {
                $corporateQuery = CorporateInquiry::where('agent_id', $agentId)
                    ->whereBetween('assigned_at', [$startDate, $endDate]);

                $corporateRows = $corporateQuery->orderByDesc('assigned_at')->get();

                $corporateDetails = $corporateRows->map(fn ($row) => [
                    'customer_name' => $row->company_name,
                    'db_type' => 'corporate',
                    'hospital_name' => null,
                    'rejection' => null,
                    'assigned_at' => $row->assigned_at ? Carbon::parse($row->assigned_at)->format('Y-m-d H:i') : null,
                    'memo' => $row->notes,
                ]);

                $allDetails = $allDetails->concat($corporateDetails);
            }

            $allDetails = $allDetails->sortByDesc('assigned_at')->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'agent_name' => $agent?->name ?? '(알 수 없음)',
                    'details' => $allDetails,
                ],
            ]);
        }

        $agents = Agent::where('is_active', true)->select('agent_id', 'name')->get();
        $allRows = collect();

        foreach ($agents as $agent) {
            if ($dbType !== 'corporate') {
                $claimQuery = ClaimRequest::with('hospital:hospital_id,hospital_name')
                    ->where('assigned_agent_id', $agent->agent_id)
                    ->whereBetween('created_at', [$startDate, $endDate]);

                if ($hospitalId) {
                    $claimQuery->where('hospital_id', $hospitalId);
                }

                if ($dbType && in_array($dbType, ['resident', 'distribution'])) {
                    $claimQuery->where('source_type', $dbType);
                }

                $claimRows = $claimQuery->get()->map(fn ($row) => [
                    'agent_name' => $agent->name,
                    'customer_name' => $row->name,
                    'db_type' => $row->source_type,
                    'hospital_name' => $row->hospital?->hospital_name,
                    'rejection' => null,
                    'assigned_at' => $row->created_at?->format('Y-m-d H:i'),
                    'memo' => $row->memo,
                ]);

                $allRows = $allRows->concat($claimRows);

                $rejectLogs = AssignmentLog::where('agent_id', $agent->agent_id)
                    ->whereIn('action', ['reject', 'recall'])
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->get();

                foreach ($rejectLogs as $log) {
                    $customerName = null;
                    $sourceType = null;
                    $hospitalName = null;
                    $logHospitalId = $log->hospital_id;

                    if ($log->notes && preg_match('/request_id: (\d+)/', $log->notes, $m)) {
                        $cr = ClaimRequest::with('hospital:hospital_id,hospital_name')->find((int) $m[1]);
                        if ($cr) {
                            if ($hospitalId && $cr->hospital_id != $hospitalId) continue;
                            if ($dbType && in_array($dbType, ['resident', 'distribution']) && $cr->source_type !== $dbType) continue;
                            $customerName = $cr->name;
                            $sourceType = $cr->source_type;
                            $hospitalName = $cr->hospital?->hospital_name;
                        } else {
                            if ($hospitalId && $logHospitalId != $hospitalId) continue;
                            preg_match('/: (.+?) \(request_id/', $log->notes, $nm);
                            $customerName = $nm[1] ?? '(삭제된 청구)';
                            $sourceType = null;
                            if ($logHospitalId) {
                                $h = PartnerHospital::where('hospital_id', $logHospitalId)->first();
                                $hospitalName = $h?->hospital_name;
                            }
                        }
                    } elseif ($log->customer_id) {
                        $customer = Customer::where('customer_id', $log->customer_id)->first();
                        if (!$customer) continue;
                        if ($hospitalId && $logHospitalId != $hospitalId) continue;
                        $customerName = $customer->name;
                        $sourceType = 'distribution';
                        if ($logHospitalId) {
                            $h = PartnerHospital::where('hospital_id', $logHospitalId)->first();
                            $hospitalName = $h?->hospital_name;
                        }
                    } else {
                        if ($hospitalId) continue;
                        if ($log->notes && preg_match('/: (.+?) \(request_id/', $log->notes, $nm)) {
                            $customerName = $nm[1];
                        } else {
                            $customerName = '(반려 처리됨)';
                        }
                        $sourceType = null;
                    }

                    $allRows->push([
                        'agent_name' => $agent->name,
                        'customer_name' => $customerName,
                        'db_type' => $sourceType,
                        'hospital_name' => $hospitalName,
                        'rejection' => $log->action === 'reject' ? '반려' : '회수',
                        'assigned_at' => $log->created_at?->format('Y-m-d H:i'),
                        'memo' => $log->reason,
                    ]);
                }
            }

            if (!$hospitalId && (!$dbType || $dbType === 'corporate')) {
                $corporateRows = CorporateInquiry::where('agent_id', $agent->agent_id)
                    ->whereBetween('assigned_at', [$startDate, $endDate])
                    ->get()->map(fn ($row) => [
                        'agent_name' => $agent->name,
                        'customer_name' => $row->company_name,
                        'db_type' => 'corporate',
                        'hospital_name' => null,
                        'rejection' => null,
                        'assigned_at' => $row->assigned_at ? Carbon::parse($row->assigned_at)->format('Y-m-d H:i') : null,
                        'memo' => $row->notes,
                    ]);

                $allRows = $allRows->concat($corporateRows);
            }
        }

        $allRows = $allRows->sortByDesc('assigned_at')->values();

        return response()->json([
            'success' => true,
            'data' => [
                'agent_name' => '전체',
                'details' => $allRows,
            ],
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:50',
            'phone' => 'sometimes|string|max:20',
            'memo' => 'nullable|string|max:1000',
        ]);

        $claimRequest = ClaimRequest::findOrFail($id);
        $claimRequest->update($validated);

        return response()->json([
            'success' => true,
            'data' => $claimRequest->load(['hospital', 'assignedAgent', 'files']),
            'message' => '청구 신청이 수정되었습니다.',
        ]);
    }

    /**
     * 상태 변경
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,assigned,completed,cancelled',
            'linked_claim_id' => 'nullable|integer',
        ]);

        $claimRequest = ClaimRequest::findOrFail($id);
        $claimRequest->update($validated);

        return response()->json([
            'success' => true,
            'data' => $claimRequest,
            'message' => '상태가 변경되었습니다.',
        ]);
    }

    private function notifyAgentClaimAssigned(string $agentId, ?string $customerName, int $count = 1, ?int $requestId = null): void
    {
        $content = $count > 1
            ? "새로운 청구신청 {$count}건이 배정되었습니다."
            : "새로운 청구신청이 배정되었습니다: " . ($customerName ?? '고객');

        Notification::create([
            'receiver_id' => $agentId,
            'receiver_type' => 'AGENT',
            'sender_type' => 'ADMIN',
            'notification_type' => 'ASSIGNMENT',
            'title' => '청구 배정 알림',
            'content' => $content,
            'is_read' => false,
            'sent_at' => now(),
            'reference_id' => $requestId,
            'reference_type' => 'claim_request',
        ]);

        try {
            app(FcmService::class)->sendToUsers('AGENT', [$agentId], '청구 배정 알림', $content, ['notification_type' => 'ASSIGNMENT', 'reference_type' => 'claim_request', 'reference_id' => (string) ($requestId ?? '')]);
        } catch (\Exception $e) {
            Log::error('청구배정 알림 FCM 발송 실패', ['agent_id' => $agentId, 'error' => $e->getMessage()]);
        }
    }

    public function addFiles(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'file|max:51200',
        ]);

        $claimRequest = ClaimRequest::with('assignedAgent:agent_id,name')->findOrFail($id);
        $uploadedFiles = [];

        foreach ($request->file('files') as $file) {
            $path = Storage::disk('s3')->put(
                'claim-requests/' . $claimRequest->request_id,
                $file
            );

            $uploadedFiles[] = $claimRequest->files()->create([
                'file_url' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
            ]);
        }

        if ($claimRequest->assigned_agent_id) {
            $agentId = $claimRequest->assigned_agent_id;
            $customerName = $claimRequest->name ?? '(알 수 없음)';
            $fileCount = count($uploadedFiles);
            $message = "고객 '{$customerName}'님의 청구신청에 추가 서류 {$fileCount}건이 전달되었습니다.";

            Notification::create([
                'receiver_id' => $agentId,
                'receiver_type' => 'AGENT',
                'sender_id' => $request->user()->admin->admin_id ?? null,
                'sender_type' => 'ADMIN',
                'notification_type' => 'CLAIM_REQUEST',
                'title' => '추가 서류 전달',
                'content' => $message,
                'is_read' => false,
                'sent_at' => now(),
                'reference_id' => $claimRequest->request_id,
                'reference_type' => 'claim_request',
            ]);

            try {
                app(FcmService::class)->sendToUsers('AGENT', [$agentId], '추가 서류 전달', $message, ['notification_type' => 'CLAIM_REQUEST', 'reference_type' => 'claim_request', 'reference_id' => (string) $claimRequest->request_id]);
            } catch (\Exception $e) {
                Log::error('추가 서류 알림 FCM 발송 실패', ['agent_id' => $agentId, 'error' => $e->getMessage()]);
            }
        }

        $claimRequest->load('files');

        return response()->json([
            'success' => true,
            'data' => $claimRequest,
            'message' => '추가 서류가 전달되었습니다.',
        ]);
    }

    public function recall(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'action_type' => 'nullable|string|in:recall,reject',
            'recall_reason' => 'nullable|string|max:500',
        ]);

        $claimRequest = ClaimRequest::with('assignedAgent:agent_id,name')->findOrFail($id);

        if (!$claimRequest->assigned_agent_id) {
            return response()->json([
                'success' => false,
                'message' => '이미 회수 또는 반려 처리된 건입니다.',
            ], 422);
        }

        $actionType = $request->input('action_type', 'recall');
        $isReject = $actionType === 'reject';
        $actionLabel = $isReject ? '반려' : '회수';
        $agentId = $claimRequest->assigned_agent_id;
        $agentName = $claimRequest->assignedAgent?->name ?? '';
        $recallReason = $request->input('recall_reason', '');
        $adminId = $request->user()->admin->admin_id ?? null;

        $claimRequest->update([
            'assigned_agent_id' => null,
            'status' => 'pending',
        ]);

        AssignmentLog::create([
            'action' => $actionType,
            'customer_id' => null,
            'agent_id' => $agentId,
            'admin_id' => $adminId,
            'assignment_id' => null,
            'hospital_id' => $claimRequest->hospital_id,
            'reason' => $recallReason ?: null,
            'notes' => "청구배정 {$actionLabel}: {$claimRequest->name} (request_id: {$claimRequest->request_id})",
        ]);

        $reasonText = $recallReason ? " (사유: {$recallReason})" : '';
        Notification::create([
            'receiver_id' => $agentId,
            'receiver_type' => 'AGENT',
            'sender_id' => $adminId,
            'sender_type' => 'ADMIN',
            'notification_type' => 'CLAIM_REQUEST',
            'title' => "청구 배정 {$actionLabel}",
            'content' => "\"{$claimRequest->name}\" 청구 배정이 {$actionLabel}되었습니다.{$reasonText}",
            'is_read' => false,
            'sent_at' => now(),
            'reference_type' => 'claim_request',
            'reference_id' => $claimRequest->request_id,
        ]);

        try {
            app(FcmService::class)->sendToUsers(
                'AGENT',
                [$agentId],
                "청구 배정 {$actionLabel}",
                "\"{$claimRequest->name}\" 청구 배정이 {$actionLabel}되었습니다.{$reasonText}",
                ['notification_type' => 'CLAIM_REQUEST', 'reference_type' => 'claim_request', 'reference_id' => $claimRequest->request_id]
            );
        } catch (\Throwable $e) {
            Log::warning("FCM 발송 실패 (청구배정 {$actionLabel}): " . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => "청구 배정이 {$actionLabel}되었습니다.",
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $claimRequest = ClaimRequest::findOrFail($id);

        foreach ($claimRequest->files as $file) {
            if ($file->file_path) {
                \Storage::disk('s3')->delete($file->file_path);
            }
            $file->delete();
        }

        $claimRequest->delete();

        return response()->json([
            'success' => true,
            'message' => '청구 신청이 삭제되었습니다.',
        ]);
    }

    private function agentDisplayName(?Agent $agent): string
    {
        if (!$agent) {
            return '(알 수 없음)';
        }
        $name = $agent->name;
        if ($agent->deleted_at) {
            return $name . ' (삭제됨)';
        }
        if (!$agent->is_active) {
            return $name . ' (비활성)';
        }
        return $name;
    }
}
