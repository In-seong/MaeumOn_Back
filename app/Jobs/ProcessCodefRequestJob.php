<?php

namespace App\Jobs;

use App\Models\CodefApiLog;
use App\Services\Codef\Credit4uService;
use App\Services\Codef\HiraMedicalInfoService;
use App\Services\Codef\NhisHealthService;
use App\Services\Codef\NhisPredictionService;
use App\Services\Insurance\InsuranceContractService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessCodefRequestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 310;
    public int $tries = 1;
    public int $maxExceptions = 1;

    public function __construct(
        public string $requestId,
        public string $serviceClass,
        public string $method,
        public array $args,
        public ?string $postProcessor = null,
        public array $postProcessorArgs = [],
        public ?string $agentId = null,
        public ?string $customerId = null,
        public ?string $apiType = null,
        public ?string $apiAction = null,
    ) {}

    public function handle(): void
    {
        $cacheKey = "codef_async:{$this->requestId}";

        try {
            Cache::put($cacheKey, ['status' => 'processing'], 600);

            $service = app($this->serviceClass);
            $result = $service->{$this->method}(...$this->args);

            if (($result['success'] ?? false) && !empty($result['data']) && $this->postProcessor) {
                $result = $this->runPostProcessor($result);
            }

            $this->logResult($result);

            Cache::put($cacheKey, [
                'status' => 'completed',
                'result' => $result,
            ], 600);

        } catch (\Exception $e) {
            Log::error('CODEF 비동기 작업 실패', [
                'request_id' => $this->requestId,
                'service' => $this->serviceClass,
                'method' => $this->method,
                'error' => $e->getMessage(),
            ]);

            $this->logResult([
                'success' => false,
                'code' => 'JOB_ERROR',
                'message' => $e->getMessage(),
            ]);

            Cache::put($cacheKey, [
                'status' => 'completed',
                'result' => [
                    'success' => false,
                    'code' => 'JOB_ERROR',
                    'message' => '처리 중 오류가 발생했습니다. 다시 시도해주세요.',
                ],
            ], 600);
        }
    }

    private function runPostProcessor(array $result): array
    {
        try {
            return match ($this->postProcessor) {
                'syncInsurance' => $this->syncInsurance($result),
                'saveMedical' => $this->saveMedical($result),
                'saveCheckup' => $this->saveCheckup($result),
                'saveHealthAge' => $this->saveHealthAge($result),
                default => $result,
            };
        } catch (\Exception $e) {
            Log::error('CODEF 후처리 실패', [
                'request_id' => $this->requestId,
                'post_processor' => $this->postProcessor,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'code' => 'SAVE_ERROR',
                'message' => '데이터 저장 중 오류가 발생했습니다.',
            ];
        }
    }

    private function syncInsurance(array $result): array
    {
        $contractService = app(InsuranceContractService::class);
        $customerId = $this->postProcessorArgs['customerId'];

        $contractService->syncContracts($customerId, $result['data']);
        $contracts = $contractService->getCustomerContracts($customerId);

        return [
            'success' => true,
            'data' => $contracts,
            'message' => '보험 계약정보가 동기화되었습니다.',
        ];
    }

    private function saveMedical(array $result): array
    {
        $service = app(HiraMedicalInfoService::class);
        $customerId = $this->postProcessorArgs['customerId'];
        $startDate = $this->postProcessorArgs['startDate'];
        $endDate = $this->postProcessorArgs['endDate'];

        $count = $service->storeMedicalInfo($customerId, $result['data'], $startDate, $endDate);

        return [
            'success' => true,
            'message' => '진료내역이 저장되었습니다.',
            'data' => ['count' => $count],
        ];
    }

    private function saveCheckup(array $result): array
    {
        $service = app(NhisHealthService::class);
        $customerId = $this->postProcessorArgs['customerId'];

        $saved = $service->storeCheckupResult($customerId, $result['data']);

        if (count($saved) === 0) {
            return [
                'success' => true,
                'code' => 'NO_RECORDS',
                'message' => '최근 10년 내 건강검진 이력이 없습니다.',
                'data' => ['count' => 0, 'checkups' => []],
            ];
        }

        return [
            'success' => true,
            'message' => '건강검진결과가 저장되었습니다.',
            'data' => ['count' => count($saved), 'checkups' => $saved],
        ];
    }

    private function saveHealthAge(array $result): array
    {
        $service = app(NhisPredictionService::class);
        $customerId = $this->postProcessorArgs['customerId'];

        $row = $service->storeHealthAge($customerId, $result['data']);

        return [
            'success' => true,
            'data' => $row,
            'message' => '건강나이가 저장되었습니다.',
        ];
    }

    private function logResult(array $result): void
    {
        if (!$this->agentId || !$this->customerId || !$this->apiType || !$this->apiAction) {
            return;
        }

        $status = match (true) {
            ($result['success'] ?? false) => CodefApiLog::STATUS_SUCCESS,
            ($result['two_way'] ?? false) => CodefApiLog::STATUS_TWO_WAY,
            default => CodefApiLog::STATUS_FAILED,
        };

        $resultCount = 0;
        if ($result['success'] && !empty($result['data'])) {
            $resultCount = is_array($result['data']) ? count($result['data']) : 0;
        }

        try {
            CodefApiLog::create([
                'agent_id' => $this->agentId,
                'customer_id' => $this->customerId,
                'api_type' => $this->apiType,
                'api_action' => $this->apiAction,
                'status' => $status,
                'result_count' => $resultCount,
                'error_message' => ($result['success'] ?? false) ? null : mb_substr($result['message'] ?? '', 0, 500),
                'billing_month' => now()->format('Y-m'),
            ]);
        } catch (\Exception $e) {
            Log::error('CODEF 비동기 로그 기록 실패', ['error' => $e->getMessage()]);
        }
    }
}
