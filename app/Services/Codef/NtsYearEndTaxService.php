<?php

namespace App\Services\Codef;

use Illuminate\Support\Facades\Log;

/**
 * 국세청 홈택스 연말정산간소화 소득세액공제자료 조회 서비스
 *
 * Endpoint: /v1/kr/public/nt/etc-yearend-tax/income-tax-credit
 * organization: "0004"
 *
 * 조회항목(inquiryTypeCD) 비트 인덱스:
 * 0:건강보험, 1:국민연금, 2:보험료, 3:의료비, 4:교육비,
 * 5:신용카드, 6:직불카드, 7:현금영수증, ...
 *
 * 미청구 보험금 탐지에 필요한 항목:
 * - index 2 (보험료): 가입 보험 목록 (보험사, 보험종류, 납입액)
 * - index 3 (의료비): 의료비 지출 + 실손보험금 수령 내역
 */
class NtsYearEndTaxService
{
    protected CodefApiService $apiService;
    protected string $organization;

    private const EP_INCOME_TAX_CREDIT = '/v1/kr/public/nt/etc-yearend-tax/income-tax-credit';

    public const API_TYPE_NTS_YEAREND = 'nts-yearend-tax';

    /** 보험료(2) + 의료비(3)만 조회 */
    private const INQUIRY_INSURANCE_MEDICAL = '001100000000000';

    public function __construct(CodefApiService $apiService)
    {
        $this->apiService = $apiService;
        $this->organization = '0004';
    }

    /**
     * 연말정산간소화 소득세액공제자료 조회 (1-Way)
     */
    public function fetchYearEndTaxData(array $data, ?string $searchYear = null): array
    {
        $params = $this->buildAuthParams($data);
        $params['inquiryTypeCD'] = self::INQUIRY_INSURANCE_MEDICAL;

        if ($searchYear) {
            $params['searchStartYear'] = $searchYear;
        }

        $params['originDataYN'] = '0';

        $result = $this->apiService->callApi(
            self::EP_INCOME_TAX_CREDIT,
            $params,
            $data['customer_id'] ?? null,
            self::API_TYPE_NTS_YEAREND
        );

        if ($this->isTwoWay($result) && isset($data['customer_id'])) {
            $this->apiService->storeTwoWayContext(
                $data['customer_id'],
                self::API_TYPE_NTS_YEAREND,
                self::EP_INCOME_TAX_CREDIT,
                $params
            );
        }

        return $result;
    }

    /**
     * 2-Way 인증 확인
     */
    public function confirmYearEndTaxData(array $twoWayInput, string $customerId): array
    {
        $context = $this->apiService->getTwoWayContext($customerId, self::API_TYPE_NTS_YEAREND);
        if (!$context) {
            return [
                'success' => false,
                'code' => 'TWO_WAY_EXPIRED',
                'message' => '추가인증 세션이 만료되었습니다.',
            ];
        }

        return $this->apiService->callApi2Way(
            $context['endpoint'] ?? self::EP_INCOME_TAX_CREDIT,
            $context['originalParams'] ?? [],
            $twoWayInput,
            $customerId,
            self::API_TYPE_NTS_YEAREND
        );
    }

    /**
     * CODEF 응답에서 보험료(2) 데이터 추출
     * → 가입 보험 목록
     */
    public static function extractInsurancePremiums(array $codefData): array
    {
        return self::extractByDeductibleItem($codefData, '2');
    }

    /**
     * CODEF 응답에서 의료비(3) 데이터 추출
     * → 의료비 지출 + 실손보험금 수령 내역
     */
    public static function extractMedicalExpenses(array $codefData): array
    {
        return self::extractByDeductibleItem($codefData, '3');
    }

    /**
     * 공제항목별 데이터 추출
     */
    private static function extractByDeductibleItem(array $codefData, string $itemCode): array
    {
        $results = [];

        if (is_array($codefData)) {
            foreach ($codefData as $item) {
                if (!is_array($item)) continue;
                $deductibleItem = $item['resDeductibleItem'] ?? null;
                if ($deductibleItem === $itemCode) {
                    $results[] = $item;
                }
            }
        }

        return $results;
    }

    /**
     * 인증 파라미터 빌드 (간편인증)
     */
    protected function buildAuthParams(array $data): array
    {
        $userName = $data['userName'] ?? '';
        $identity = $data['identity'] ?? '';
        $phoneNo = $data['phoneNo'] ?? '';
        $telecom = $data['telecom'] ?? '';
        $loginType = $data['loginType'] ?? '5';

        if ($identity === '' || $userName === '' || $phoneNo === '') {
            throw new \RuntimeException('인증정보(이름/주민번호/전화번호)를 입력해주세요.');
        }

        $identityDigits = preg_replace('/\D/', '', $identity);

        $params = [
            'organization' => $this->organization,
            'loginType' => $loginType,
            'loginTypeLevel' => (string) $data['loginTypeLevel'],
            'userName' => $userName,
            'identity' => $identityDigits,
            'phoneNo' => preg_replace('/\D/', '', $phoneNo),
            'telecom' => (string) $telecom,
            'id' => $data['customer_id'] ?? null,
        ];

        return $params;
    }

    private function isTwoWay(array $result): bool
    {
        return ($result['two_way'] ?? false) === true;
    }
}
