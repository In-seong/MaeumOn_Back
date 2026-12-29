<?php

namespace App\Services;

use App\Models\InsuranceClaim;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TelnyxFaxService
{
    protected string $apiKey;
    protected string $connectionId;
    protected string $fromNumber;
    protected string $webhookUrl;

    public function __construct()
    {
        $this->apiKey = config('telnyx.api_key');
        $this->connectionId = config('telnyx.connection_id');
        $this->fromNumber = config('telnyx.from_number');
        $this->webhookUrl = config('telnyx.webhook_url');
    }

    public function sendFax(InsuranceClaim $claim, string $pdfBinary, string $toNumber): array
    {
        $indexCode = "claim_{$claim->claim_id}_" . time();

        try {
            $mediaUrl = $this->uploadAndGetUrl($claim, $pdfBinary);

            if (!$mediaUrl) {
                return ['success' => false, 'message' => 'Telnyx용 PDF URL 생성에 실패했습니다.'];
            }

            $toE164 = $this->toE164($toNumber);

            $payload = [
                'connection_id' => $this->connectionId,
                'media_url' => $mediaUrl,
                'to' => $toE164,
                'from' => $this->fromNumber,
                'quality' => 'high',
                't38_enabled' => true,
                'monochrome' => true,
            ];

            if ($this->webhookUrl) {
                $payload['webhook_url'] = $this->webhookUrl;
            }

            $response = Http::withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'Content-Type' => 'application/json',
            ])
                ->timeout(30)
                ->post('https://api.telnyx.com/v2/faxes', $payload);

            $body = $response->json();

            Log::info('Telnyx: 팩스 발송 요청', [
                'claim_id' => $claim->claim_id,
                'to_number' => $toE164,
                'index_code' => $indexCode,
                'response_status' => $response->status(),
                'fax_id' => $body['data']['id'] ?? null,
                'status' => $body['data']['status'] ?? null,
            ]);

            if ($response->successful()) {
                $faxId = $body['data']['id'] ?? null;

                return [
                    'success' => true,
                    'message' => '팩스가 Telnyx를 통해 발송 요청되었습니다.',
                    'fax_number' => $toNumber,
                    'reference_id' => $indexCode,
                    'telnyx_fax_id' => $faxId,
                    'sent_at' => now()->toDateTimeString(),
                ];
            }

            Log::error('Telnyx: 팩스 발송 실패', [
                'claim_id' => $claim->claim_id,
                'status' => $response->status(),
                'body' => $body,
            ]);

            $errorMessage = $body['errors'][0]['detail'] ?? $body['errors'][0]['title'] ?? '알 수 없는 오류';

            return [
                'success' => false,
                'message' => 'Telnyx 팩스 발송 실패: ' . $errorMessage,
            ];

        } catch (\Exception $e) {
            Log::error('Telnyx: 팩스 발송 예외', [
                'claim_id' => $claim->claim_id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Telnyx 팩스 발송 중 오류: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * S3에 임시 저장 후 presigned URL 생성 (Telnyx가 PDF를 가져갈 수 있도록)
     */
    private function uploadAndGetUrl(InsuranceClaim $claim, string $pdfBinary): ?string
    {
        try {
            if ($claim->generated_pdf_path && Storage::disk('s3')->exists($claim->generated_pdf_path)) {
                return Storage::disk('s3')->temporaryUrl($claim->generated_pdf_path, now()->addMinutes(30));
            }

            $path = "fax-temp/claim_{$claim->claim_id}_" . time() . '.pdf';
            Storage::disk('s3')->put($path, $pdfBinary);

            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(30));

        } catch (\Exception $e) {
            Log::error('Telnyx: presigned URL 생성 실패', [
                'claim_id' => $claim->claim_id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * 한국 전화번호를 E.164 형식으로 변환
     * 02-1234-5678 → +8221234567
     * 031-123-4567 → +82311234567
     */
    private function toE164(string $number): string
    {
        $number = preg_replace('/[^0-9]/', '', $number);

        if (str_starts_with($number, '82')) {
            return '+' . $number;
        }

        if (str_starts_with($number, '0')) {
            return '+82' . substr($number, 1);
        }

        return '+82' . $number;
    }

    /**
     * Telnyx 웹훅 콜백 처리
     */
    public function handleWebhook(array $payload): void
    {
        $eventType = $payload['data']['event_type'] ?? null;
        $faxId = $payload['data']['payload']['fax_id'] ?? null;
        $status = $payload['data']['payload']['status'] ?? null;
        $direction = $payload['data']['payload']['direction'] ?? null;

        Log::info('Telnyx webhook', [
            'event_type' => $eventType,
            'fax_id' => $faxId,
            'status' => $status,
        ]);

        if (!$faxId || $direction !== 'outbound') {
            return;
        }

        $claim = InsuranceClaim::where('fax_batch_id', 'like', 'claim_%')
            ->whereNotNull('fax_sent_at')
            ->latest('fax_sent_at')
            ->get()
            ->first(function ($c) use ($faxId) {
                return str_contains($c->fax_batch_id ?? '', $faxId);
            });

        if (!$claim) {
            Log::warning('Telnyx webhook: 매칭 청구 건 없음', ['fax_id' => $faxId]);
            return;
        }

        match ($eventType) {
            'fax.delivered' => $claim->update([
                'fax_status' => 'sent',
                'fax_result_code' => 'TELNYX_DELIVERED',
            ]),
            'fax.failed' => $claim->update([
                'fax_status' => 'failed',
                'fax_result_code' => 'TELNYX_FAILED',
            ]),
            default => null,
        };
    }
}
