<?php

namespace App\Services;

use App\Models\InsuranceClaim;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SolapiFaxService
{
    protected string $apiKey;
    protected string $apiSecret;
    protected string $fromNumber;
    protected string $baseUrl;

    public function __construct()
    {
        $this->apiKey = config('solapi.api_key');
        $this->apiSecret = config('solapi.api_secret');
        $this->fromNumber = config('solapi.from_number');
        $this->baseUrl = config('solapi.base_url', 'https://api.solapi.com');
    }

    public function sendFax(InsuranceClaim $claim, string $pdfBinary, string $toNumber): array
    {
        $indexCode = "claim_{$claim->claim_id}_" . time();

        try {
            $fileId = $this->uploadFile($pdfBinary, "claim_{$claim->claim_id}.pdf");

            if (!$fileId) {
                return ['success' => false, 'message' => '솔라피 파일 업로드에 실패했습니다.'];
            }

            $response = Http::withHeaders($this->buildHeaders())
                ->timeout(30)
                ->post("{$this->baseUrl}/messages/v4/send", [
                    'message' => [
                        'to' => $toNumber,
                        'from' => $this->fromNumber,
                        'faxOptions' => [
                            'fileIds' => [$fileId],
                        ],
                    ],
                ]);

            $body = $response->json();

            Log::info('Solapi: 팩스 발송 요청', [
                'claim_id' => $claim->claim_id,
                'to_number' => $toNumber,
                'index_code' => $indexCode,
                'file_id' => $fileId,
                'response_status' => $response->status(),
                'response' => $body,
            ]);

            if ($response->successful()) {
                $groupId = $body['groupId'] ?? null;
                $messageId = $body['messageId'] ?? null;

                return [
                    'success' => true,
                    'message' => "팩스가 솔라피를 통해 발송 요청되었습니다.",
                    'fax_number' => $toNumber,
                    'reference_id' => $indexCode,
                    'solapi_group_id' => $groupId,
                    'solapi_message_id' => $messageId,
                    'sent_at' => now()->toDateTimeString(),
                ];
            }

            Log::error('Solapi: 팩스 발송 실패', [
                'claim_id' => $claim->claim_id,
                'status' => $response->status(),
                'body' => $body,
            ]);

            $errorMessage = $body['errorMessage'] ?? $body['errorCode'] ?? '알 수 없는 오류';

            return [
                'success' => false,
                'message' => '팩스 발송 요청이 실패했습니다. 잠시 후 다시 시도해주세요.',
            ];

        } catch (\Exception $e) {
            Log::error('Solapi: 팩스 발송 예외', [
                'claim_id' => $claim->claim_id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => '팩스 발송 요청 중 오류가 발생했습니다. 잠시 후 다시 시도해주세요.',
            ];
        }
    }

    private function uploadFile(string $pdfBinary, string $fileName): ?string
    {
        try {
            $base64 = base64_encode($pdfBinary);

            $response = Http::withHeaders($this->buildHeaders())
                ->timeout(30)
                ->post("{$this->baseUrl}/storage/v1/files", [
                    'file' => $base64,
                    'type' => 'FAX',
                    'name' => $fileName,
                ]);

            $body = $response->json();

            if ($response->successful() && isset($body['fileId'])) {
                Log::info('Solapi: 파일 업로드 성공', [
                    'file_id' => $body['fileId'],
                    'file_name' => $fileName,
                    'size' => round(strlen($pdfBinary) / 1024) . 'KB',
                ]);
                return $body['fileId'];
            }

            Log::error('Solapi: 파일 업로드 실패', [
                'status' => $response->status(),
                'body' => $body,
            ]);

            return null;

        } catch (\Exception $e) {
            Log::error('Solapi: 파일 업로드 예외', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function buildHeaders(): array
    {
        $date = now()->toIso8601String();
        $salt = Str::random(32);
        $signature = hash_hmac('sha256', $date . $salt, $this->apiSecret);

        return [
            'Authorization' => "HMAC-SHA256 apiKey={$this->apiKey}, date={$date}, salt={$salt}, signature={$signature}",
            'Content-Type' => 'application/json',
        ];
    }
}
