<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class OcrService
{
    private string $apiKey;
    private string $model = 'claude-haiku-5-5';
    private int $maxTokens = 4096;

    private const EXTRACTION_PROMPT = <<<'PROMPT'
이 이미지는 보험금 청구를 위해 제출된 의료 서류입니다.
다음 항목을 추출해주세요. 없는 항목은 null로 표시하세요.
주민등록번호 뒷자리는 반드시 ******으로 마스킹하세요.

반드시 아래 JSON 형식으로만 응답하세요. JSON 외 다른 텍스트는 포함하지 마세요:

{
  "document_type": "서류 종류 (진단서/진료비영수증/통원확인서/입퇴원확인서/사업자등록증/통장사본/기타)",
  "patient_name": "환자 이름",
  "patient_rrn": "주민번호 앞 6자리-****** (뒷자리 마스킹)",
  "hospital_name": "병원/의료기관 이름",
  "diagnosis": "진단명/상병명",
  "diagnosis_code": "상병코드 (M77.1 등)",
  "accident_date": "사고일 (YYYY-MM-DD)",
  "treatment_start_date": "진료 시작일 (YYYY-MM-DD)",
  "treatment_end_date": "진료 종료일 (YYYY-MM-DD)",
  "admission_date": "입원일 (YYYY-MM-DD)",
  "discharge_date": "퇴원일 (YYYY-MM-DD)",
  "total_amount": "총 진료비 (숫자만)",
  "patient_copay": "본인부담금 (숫자만)",
  "department": "진료과",
  "doctor_name": "의사명",
  "hospital_phone": "병원 전화번호",
  "hospital_address": "병원 주소"
}
PROMPT;

    public function __construct()
    {
        $this->apiKey = config('services.anthropic.api_key', '');
    }

    public function extractFromImageData(string $imageData, string $mediaType = 'image/jpeg'): array
    {
        if (empty($this->apiKey)) {
            throw new \RuntimeException('OCR 서비스가 설정되지 않았습니다.');
        }

        $payload = $this->buildPayload($imageData, $mediaType);

        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $this->buildHeaders(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            Log::error('OCR API curl error', ['error' => $error]);
            throw new \RuntimeException('AI 서비스 연결에 실패했습니다.');
        }

        return $this->parseResponse($response, $httpCode);
    }

    /**
     * 여러 파일을 동시에 OCR 처리 (curl_multi)
     * @param array<int, array{data: string, media_type: string, key: string}> $items
     * @return array<string, array{success: bool, fields?: array, input_tokens?: int, output_tokens?: int, error?: string}>
     */
    public function extractBatch(array $items): array
    {
        if (empty($this->apiKey)) {
            throw new \RuntimeException('OCR 서비스가 설정되지 않았습니다.');
        }

        if (empty($items)) {
            return [];
        }

        $mh = curl_multi_init();
        $handles = [];

        foreach ($items as $item) {
            $payload = $this->buildPayload($item['data'], $item['media_type']);
            $ch = curl_init('https://api.anthropic.com/v1/messages');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => $this->buildHeaders(),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$item['key']] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running > 0);

        $results = [];
        foreach ($handles as $key => $ch) {
            $response = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($error) {
                Log::error('OCR batch curl error', ['key' => $key, 'error' => $error]);
                $results[$key] = ['success' => false, 'error' => 'AI 서비스 연결에 실패했습니다.'];
                continue;
            }

            try {
                $parsed = $this->parseResponse($response, $httpCode);
                $results[$key] = [
                    'success' => true,
                    'fields' => $parsed['fields'],
                    'input_tokens' => $parsed['input_tokens'],
                    'output_tokens' => $parsed['output_tokens'],
                ];
            } catch (\Throwable $e) {
                Log::error('OCR batch parse error', ['key' => $key, 'error' => $e->getMessage()]);
                $results[$key] = ['success' => false, 'error' => '이미지 분석에 실패했습니다.'];
            }
        }

        curl_multi_close($mh);

        return $results;
    }

    public function extractFromS3Path(string $s3Path): array
    {
        $imageData = Storage::disk('s3')->get($s3Path);
        if (!$imageData) {
            throw new \RuntimeException('파일을 찾을 수 없습니다.');
        }

        $mediaType = $this->guessMediaType($s3Path);
        return $this->extractFromImageData($imageData, $mediaType);
    }

    private function buildPayload(string $imageData, string $mediaType): array
    {
        $base64 = base64_encode($imageData);
        $isPdf = $mediaType === 'application/pdf';

        $sourceBlock = $isPdf
            ? [
                'type' => 'document',
                'source' => [
                    'type' => 'base64',
                    'media_type' => 'application/pdf',
                    'data' => $base64,
                ],
            ]
            : [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $mediaType,
                    'data' => $base64,
                ],
            ];

        return [
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        $sourceBlock,
                        [
                            'type' => 'text',
                            'text' => self::EXTRACTION_PROMPT,
                        ],
                    ],
                ],
            ],
        ];
    }

    private function buildHeaders(): array
    {
        return [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];
    }

    private function parseResponse(string $response, int $httpCode): array
    {
        if ($httpCode !== 200) {
            Log::error('OCR API error', ['status' => $httpCode, 'response' => $response]);
            throw new \RuntimeException('AI 서비스 처리 중 오류가 발생했습니다.');
        }

        $result = json_decode($response, true);
        if (!$result || !isset($result['content'])) {
            Log::error('OCR API invalid response', ['response' => $response]);
            throw new \RuntimeException('AI 응답을 처리할 수 없습니다.');
        }

        $text = '';
        foreach ($result['content'] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text = $block['text'];
                break;
            }
        }

        $usage = $result['usage'] ?? [];

        return [
            'fields' => $this->parseJson($text),
            'input_tokens' => $usage['input_tokens'] ?? 0,
            'output_tokens' => $usage['output_tokens'] ?? 0,
        ];
    }

    private function parseJson(string $text): array
    {
        $text = trim($text);

        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $m)) {
            $text = trim($m[1]);
        }

        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        Log::warning('OCR JSON parse failed', ['raw' => mb_substr($text, 0, 500)]);
        return ['raw_text' => $text];
    }

    private function guessMediaType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'image/jpeg',
        };
    }
}
