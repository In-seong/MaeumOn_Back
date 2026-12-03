<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\CodefApiLog;
use App\Models\ConsentTemplate;
use App\Models\Customer;
use App\Models\UnclaimedConsent;
use App\Models\UnclaimedResult;
use App\Models\UnclaimedSession;
use App\Services\Codef\HiraMedicalInfoService;
use App\Services\Codef\NtsYearEndTaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class AgentUnclaimedController extends Controller
{
    public function __construct(
        private readonly HiraMedicalInfoService $hiraService,
        private readonly NtsYearEndTaxService $ntsService,
    ) {}
    /**
     * GET /api/agent/unclaimed/sessions
     */
    public function index(Request $request): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $query = UnclaimedSession::where('agent_id', $agentId)
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        $sessions = $query->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $sessions]);
    }

    /**
     * POST /api/agent/unclaimed/sessions
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'nullable|string|exists:customer,customer_id',
            'customer_name' => 'required|string|max:50',
            'customer_phone' => 'required|string|max:20',
            'customer_birth_date' => 'required|date',
            'customer_resident_number' => 'nullable|string|max:20',
            'customer_address' => 'nullable|string|max:255',
            'customer_detailed_address' => 'nullable|string|max:255',
            'customer_gender' => 'nullable|in:M,F,OTHER',
            'customer_telecom' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $agentId = $request->user()->agent->agent_id;

        if ($request->filled('customer_id')) {
            $customer = Customer::where('customer_id', $request->customer_id)
                ->where('agent_id', $agentId)
                ->first();

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => '해당 고객을 찾을 수 없습니다.',
                ], 404);
            }
        }

        $session = UnclaimedSession::create([
            'agent_id' => $agentId,
            'customer_id' => $request->customer_id,
            'customer_name' => $request->customer_name,
            'customer_phone' => $request->customer_phone,
            'customer_birth_date' => $request->customer_birth_date,
            'customer_resident_number' => $request->customer_resident_number,
            'customer_address' => $request->customer_address,
            'customer_detailed_address' => $request->customer_detailed_address,
            'customer_gender' => $request->customer_gender,
            'customer_telecom' => $request->customer_telecom,
            'status' => 'consent',
        ]);

        return response()->json([
            'success' => true,
            'data' => $session,
            'message' => '세션이 생성되었습니다.',
        ], 201);
    }

    /**
     * GET /api/agent/unclaimed/sessions/{sessionId}
     */
    public function show(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $session->load(['results', 'consents.template']);

        return response()->json(['success' => true, 'data' => $session]);
    }

    /**
     * GET /api/agent/unclaimed/consent-templates
     */
    public function consentTemplates(): JsonResponse
    {
        $templates = ConsentTemplate::where('is_active', true)
            ->whereIn('consent_type', [
                ConsentTemplate::TYPE_UNCLAIMED_SENSITIVE,
                ConsentTemplate::TYPE_UNCLAIMED_PERSONAL,
                ConsentTemplate::TYPE_UNCLAIMED_THIRD_PARTY,
                ConsentTemplate::TYPE_UNCLAIMED_TERMS,
                ConsentTemplate::TYPE_UNCLAIMED_MEDICAL_RECORD,
                ConsentTemplate::TYPE_UNCLAIMED_MEDICAL_PROXY,
            ])
            ->orderBy('consent_template_id')
            ->get();

        return response()->json(['success' => true, 'data' => $templates]);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/consents
     */
    public function submitConsents(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $validator = Validator::make($request->all(), [
            'consent_template_ids' => 'required|array|min:1',
            'consent_template_ids.*' => 'integer|exists:consent_template,consent_template_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $now = now();
        $ip = $request->ip();

        foreach ($request->consent_template_ids as $templateId) {
            UnclaimedConsent::updateOrCreate(
                [
                    'session_id' => $session->session_id,
                    'consent_template_id' => $templateId,
                ],
                [
                    'agreed_at' => $now,
                    'ip_address' => $ip,
                ]
            );
        }

        $session->update(['status' => 'identity_verify']);

        return response()->json([
            'success' => true,
            'data' => $session->fresh()->load('consents.template'),
            'message' => '동의서가 제출되었습니다.',
        ]);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/id-card
     */
    public function uploadIdCard(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $validator = Validator::make($request->all(), [
            'id_card' => 'required|image|max:10240',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        if ($session->id_card_path) {
            Storage::disk('s3')->delete($session->id_card_path);
        }

        $path = $request->file('id_card')->store(
            "unclaimed/{$session->session_id}/id-card",
            's3'
        );

        $session->update([
            'id_card_path' => $path,
            'status' => 'signature',
        ]);

        return response()->json([
            'success' => true,
            'data' => $session->fresh(),
            'message' => '신분증이 업로드되었습니다.',
        ]);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/signature
     */
    public function uploadSignature(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $validator = Validator::make($request->all(), [
            'signature' => 'required|file|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        if ($session->signature_path) {
            Storage::disk('s3')->delete($session->signature_path);
        }

        $path = $request->file('signature')->store(
            "unclaimed/{$session->session_id}/signature",
            's3'
        );

        $session->update(['signature_path' => $path]);

        return response()->json([
            'success' => true,
            'data' => $session->fresh(),
            'message' => '전자서명이 저장되었습니다.',
        ]);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/fetch
     * CODEF 2-Way 인증 시작 (심평원 진료내역 + 홈택스)
     */
    public function startFetch(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $validator = Validator::make($request->all(), [
            'loginTypeLevel' => 'required|string|in:0,1,2,3,4,5,6,7,8,10',
            'telecom' => 'required|string|in:0,1,2,3,4,5',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $session->update([
            'status' => 'fetching',
            'auth_login_type_level' => $request->loginTypeLevel,
            'auth_telecom' => $request->telecom,
        ]);

        $defaults = HiraMedicalInfoService::defaultDateRange();
        $contextId = 'unclaimed_' . $session->session_id;

        try {
            $result = $this->hiraService->fetchMedicalInfo(
                [
                    'customer' => null,
                    'customer_id' => $contextId,
                    'loginType' => '5',
                    'loginTypeLevel' => $request->loginTypeLevel,
                    'userName' => $session->customer_name,
                    'identity' => $session->customer_resident_number,
                    'phoneNo' => $session->customer_phone,
                    'telecom' => $request->telecom,
                ],
                $defaults['start'],
                $defaults['end'],
                true
            );
        } catch (\RuntimeException $e) {
            $session->update(['status' => 'identity_verify']);
            return response()->json([
                'success' => false,
                'code' => 'MISSING_CUSTOMER_INFO',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($result['two_way'] ?? false) {
            Log::info('숨은보험금 2-Way 인증 시작', ['session_id' => $sessionId]);
            return $this->buildCodefResponse($result);
        }

        if ($result['success'] && !empty($result['data'])) {
            $this->storeMedicalResults($session, $result['data'], $defaults['start'], $defaults['end']);
            $session->update(['status' => 'analyzing']);
            return response()->json([
                'success' => true,
                'data' => ['session_id' => $session->session_id, 'status' => 'analyzing'],
                'message' => '진료내역 수신 완료. 분석을 시작합니다.',
            ]);
        }

        $session->update(['status' => 'identity_verify']);
        return $this->buildCodefResponse($result);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/fetch/confirm
     * 2-Way 인증 확인
     */
    public function confirmFetch(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $defaults = HiraMedicalInfoService::defaultDateRange();
        $contextId = 'unclaimed_' . $session->session_id;
        $twoWayInput = $request->except(['is_confirm']);

        $result = $this->hiraService->confirmMedicalInfo($twoWayInput, $contextId);

        if ($result['success'] && !empty($result['data'])) {
            $this->storeMedicalResults($session, $result['data'], $defaults['start'], $defaults['end']);
            $session->update(['status' => 'analyzing']);
            return response()->json([
                'success' => true,
                'data' => ['session_id' => $session->session_id, 'status' => 'analyzing'],
                'message' => '인증이 완료되었습니다. 분석을 시작합니다.',
            ]);
        }

        return $this->buildCodefResponse($result);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/analyze
     * 진료내역 vs 보험계약 매칭 분석
     */
    public function analyze(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $session->update(['status' => 'analyzing']);

        try {
            $results = $this->performAnalysis($session);

            $totalAmount = collect($results)->sum('estimated_claim_amount');

            $customerId = $session->customer_id;
            if (!$customerId) {
                $customerId = $this->autoRegisterCustomer($session, $request->user()->agent->agent_id);
            }

            $session->update([
                'status' => 'completed',
                'total_unclaimed_amount' => $totalAmount,
                'analyzed_at' => now(),
                'customer_id' => $customerId,
            ]);

            return response()->json([
                'success' => true,
                'data' => $session->fresh()->load('results'),
                'message' => '분석이 완료되었습니다.',
            ]);
        } catch (\Exception $e) {
            Log::error('숨은보험금 분석 실패', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => '분석 중 오류가 발생했습니다: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/agent/unclaimed/sessions/{sessionId}/results
     */
    public function results(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $results = UnclaimedResult::where('session_id', $sessionId)
            ->orderBy('visit_date', 'desc')
            ->get();

        return response()->json(['success' => true, 'data' => $results]);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/fetch-nts
     * 국세청 연말정산간소화 2-Way 인증 시작
     */
    public function startNtsFetch(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $contextId = 'unclaimed_' . $session->session_id;

        $loginTypeLevel = $session->auth_login_type_level;
        $telecom = $session->auth_telecom;

        if (!$loginTypeLevel || $telecom === null || $telecom === '') {
            return response()->json([
                'success' => false,
                'message' => '인증 정보가 없습니다. 본인인증을 먼저 진행해주세요.',
            ], 422);
        }

        $currentYear = (string) date('Y');

        try {
            $result = $this->ntsService->fetchYearEndTaxData(
                [
                    'customer_id' => $contextId,
                    'loginType' => '5',
                    'loginTypeLevel' => $loginTypeLevel,
                    'userName' => $session->customer_name,
                    'identity' => $session->customer_resident_number,
                    'phoneNo' => $session->customer_phone,
                    'telecom' => $telecom,
                ],
                $currentYear
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'code' => 'NTS_FETCH_ERROR',
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($result['two_way'] ?? false) {
            Log::info('숨은보험금 NTS 2-Way 인증 시작', ['session_id' => $sessionId]);
            return $this->buildCodefResponse($result);
        }

        if ($result['success'] && !empty($result['data'])) {
            $this->storeNtsData($session, $result['data']);
            return response()->json([
                'success' => true,
                'data' => ['session_id' => $session->session_id, 'nts_fetched' => true],
                'message' => '국세청 데이터 수신 완료.',
            ]);
        }

        return $this->buildCodefResponse($result);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/fetch-nts/confirm
     * 국세청 2-Way 인증 확인
     */
    public function confirmNtsFetch(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        $contextId = 'unclaimed_' . $session->session_id;
        $twoWayInput = $request->except(['is_confirm']);

        $result = $this->ntsService->confirmYearEndTaxData($twoWayInput, $contextId);

        if ($result['success'] && !empty($result['data'])) {
            $this->storeNtsData($session, $result['data']);
            return response()->json([
                'success' => true,
                'data' => ['session_id' => $session->session_id, 'nts_fetched' => true],
                'message' => '국세청 인증이 완료되었습니다.',
            ]);
        }

        return $this->buildCodefResponse($result);
    }

    /**
     * POST /api/agent/unclaimed/sessions/{sessionId}/cancel
     */
    public function cancel(Request $request, int $sessionId): JsonResponse
    {
        $session = $this->resolveSession($request, $sessionId);
        if ($session instanceof JsonResponse) return $session;

        if ($session->status === 'completed') {
            return response()->json([
                'success' => false,
                'message' => '이미 완료된 세션은 취소할 수 없습니다.',
            ], 422);
        }

        $session->update(['status' => 'cancelled']);

        return response()->json([
            'success' => true,
            'data' => $session->fresh(),
            'message' => '세션이 취소되었습니다.',
        ]);
    }

    /**
     * 세션 조회 + 소유권 검증
     */
    private function resolveSession(Request $request, int $sessionId): UnclaimedSession|JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $session = UnclaimedSession::where('session_id', $sessionId)
            ->where('agent_id', $agentId)
            ->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => '세션을 찾을 수 없습니다.',
            ], 404);
        }

        return $session;
    }

    /**
     * 진료내역 vs 보험계약 매칭 분석
     * 해당 고객의 진료내역(medical_record)과 보험계약(insurance)을 비교하여
     * 미청구 건을 식별합니다.
     */
    private function performAnalysis(UnclaimedSession $session): array
    {
        $customerId = $session->customer_id;
        if (!$customerId) {
            return UnclaimedResult::where('session_id', $session->session_id)
                ->orderBy('visit_date', 'desc')
                ->get()
                ->toArray();
        }

        $medicalRecords = \App\Models\MedicalRecord::where('customer_id', $customerId)
            ->orderBy('treatment_date', 'desc')
            ->get();

        $insurances = \App\Models\Insurance::where('customer_id', $customerId)
            ->where('contract_status', 'active')
            ->get();

        if ($medicalRecords->isEmpty() || $insurances->isEmpty()) {
            return [];
        }

        $results = [];

        foreach ($medicalRecords as $record) {
            $hasExistingClaim = \App\Models\InsuranceClaim::where('customer_id', $customerId)
                ->where('accident_date', $record->treatment_date)
                ->exists();

            if ($hasExistingClaim) {
                continue;
            }

            foreach ($insurances as $insurance) {
                $estimatedAmount = $this->estimateClaimAmount($record, $insurance);
                if ($estimatedAmount <= 0) {
                    continue;
                }

                $result = UnclaimedResult::create([
                    'session_id' => $session->session_id,
                    'medical_record_id' => $record->record_id ?? null,
                    'insurance_id' => $insurance->insurance_id,
                    'visit_date' => $record->treatment_date,
                    'hospital_name' => $record->hospital_name ?? '',
                    'diagnosis' => $record->diagnosis_name ?? '',
                    'treatment_type' => $record->treatment_type ?? '통원',
                    'total_cost' => $record->medical_cost ?? 0,
                    'estimated_claim_amount' => $estimatedAmount,
                    'matched_insurance_product' => $insurance->product_name ?? '',
                    'matched_coverage' => $insurance->insurance_type ?? '',
                    'claim_status' => 'unclaimed',
                ]);

                $results[] = $result;
                break;
            }
        }

        return $results;
    }

    /**
     * 청구 가능 금액 추정 (기본 로직)
     */
    private function estimateClaimAmount($record, $insurance): float
    {
        $ownCharge = (float) ($record->medical_cost ?? 0);
        if ($ownCharge <= 0) {
            return 0;
        }

        $treatmentType = $record->treatment_type ?? '';

        if (str_contains($treatmentType, '입원')) {
            return $ownCharge * 0.8;
        }

        if ($ownCharge >= 10000) {
            return $ownCharge * 0.7;
        }

        return 0;
    }

    private function buildCodefResponse(array $result): JsonResponse
    {
        $statusCode = 200;

        if (!($result['success'] ?? false)) {
            $code = $result['code'] ?? 'ERROR';

            if ($code === 'CF-03002' || ($result['two_way'] ?? false)) {
                $statusCode = 200;
            } elseif (str_starts_with($code, 'CF-')) {
                $statusCode = 200;
            } elseif (in_array($code, ['TWO_WAY_EXPIRED', 'INVALID_API_TYPE'])) {
                $statusCode = 400;
            } elseif ($code === 'INVALID_IDENTITY') {
                $statusCode = 422;
            } elseif ($code === 'TIMEOUT') {
                $statusCode = 504;
            } else {
                $statusCode = 422;
            }
        }

        $response = [
            'success' => $result['success'] ?? false,
            'code' => $result['code'] ?? null,
            'message' => $result['message'] ?? '',
        ];

        if (isset($result['data'])) {
            $response['data'] = $result['data'];
        }
        if (isset($result['two_way'])) {
            $response['two_way'] = $result['two_way'];
        }
        if (isset($result['extraInfo'])) {
            $response['extraInfo'] = $result['extraInfo'];
        }

        return response()->json($response, $statusCode);
    }

    private function storeNtsData(UnclaimedSession $session, $codefData): void
    {
        $dataArray = is_array($codefData) ? $codefData : [];

        $session->update([
            'nts_insurance_data' => $dataArray,
            'nts_fetched_at' => now(),
        ]);

        Log::info('NTS 연말정산간소화 데이터 저장', [
            'session_id' => $session->session_id,
            'items_count' => count($dataArray),
        ]);
    }

    /**
     * GET /api/agent/unclaimed/in-progress
     */
    public function inProgress(Request $request): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $session = UnclaimedSession::where('agent_id', $agentId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderByDesc('updated_at')
            ->first();

        return response()->json([
            'success' => true,
            'data' => $session,
        ]);
    }

    /**
     * GET /api/agent/unclaimed/by-customer/{customerId}
     */
    public function byCustomer(Request $request, string $customerId): JsonResponse
    {
        $agentId = $request->user()->agent->agent_id;

        $sessions = UnclaimedSession::where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->where('status', 'completed')
            ->with('results')
            ->orderByDesc('analyzed_at')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    private function autoRegisterCustomer(UnclaimedSession $session, string $agentId): ?string
    {
        $phone = preg_replace('/\D/', '', $session->customer_phone ?? '');
        $name = $session->customer_name;

        $existing = Customer::where('agent_id', $agentId)
            ->where('is_active', true)
            ->where('name', $name)
            ->where('phone', $phone)
            ->first();

        if ($existing) {
            return $existing->customer_id;
        }

        $lastCustomer = Customer::withTrashed()
            ->where('customer_id', 'like', 'C%')
            ->orderByRaw('CAST(SUBSTRING(customer_id, 2) AS UNSIGNED) DESC')
            ->first();
        $nextNum = $lastCustomer
            ? (int) substr($lastCustomer->customer_id, 1) + 1
            : 1;
        $customerId = 'C' . str_pad((string) $nextNum, 7, '0', STR_PAD_LEFT);

        $rrn = $session->customer_resident_number;
        if ($rrn) {
            $rrn = preg_replace('/\D/', '', $rrn);
        }

        Customer::create([
            'customer_id' => $customerId,
            'agent_id' => $agentId,
            'name' => $name,
            'phone' => $phone,
            'birth_date' => $session->customer_birth_date,
            'gender' => $session->customer_gender,
            'resident_number' => $rrn,
            'address' => $session->customer_address,
            'detailed_address' => $session->customer_detailed_address,
            'telecom' => $session->customer_telecom,
            'acquisition_channel' => '숨은보험금',
            'is_active' => true,
        ]);

        return $customerId;
    }

    private function storeMedicalResults(UnclaimedSession $session, array $codefData, string $startDate, string $endDate): void
    {
        if ($session->customer_id) {
            $this->hiraService->storeMedicalInfo($session->customer_id, $codefData, $startDate, $endDate);
            return;
        }

        $basicList = $codefData['resBasicTreatList'] ?? [];
        if (empty($basicList)) {
            return;
        }

        UnclaimedResult::where('session_id', $session->session_id)->delete();

        foreach ($basicList as $basic) {
            $treatDate = $basic['resTreatStartDate'] ?? null;
            if (!$treatDate) continue;

            $normalizedDate = preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1-$2-$3', $treatDate);
            $ownCharge = (float) str_replace(',', '', $basic['resDeductibleAmt'] ?? '0');

            if ($ownCharge <= 0) continue;

            $treatmentType = $basic['resTreatType'] ?? '통원';
            $estimatedAmount = str_contains($treatmentType, '입원')
                ? $ownCharge * 0.8
                : ($ownCharge >= 10000 ? $ownCharge * 0.7 : 0);

            if ($estimatedAmount <= 0) continue;

            UnclaimedResult::create([
                'session_id' => $session->session_id,
                'visit_date' => $normalizedDate,
                'hospital_name' => $basic['resHospitalName'] ?? '',
                'diagnosis' => $basic['resDiseaseName'] ?? '',
                'treatment_type' => $treatmentType,
                'total_cost' => $ownCharge,
                'estimated_claim_amount' => $estimatedAmount,
                'matched_insurance_product' => '',
                'matched_coverage' => '',
                'claim_status' => 'unclaimed',
            ]);
        }
    }
}
