<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Services\OcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AiClaimController extends Controller
{
    protected OcrService $ocrService;

    public function __construct(OcrService $ocrService)
    {
        $this->ocrService = $ocrService;
    }

    public function ocr(Request $request): JsonResponse
    {
        $request->validate([
            'files' => 'required|array',
            'files.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:51200',
        ], [
            'files.required' => '파일을 첨부해주세요.',
            'files.*.max' => '파일 크기는 50MB 이하여야 합니다.',
            'files.*.mimes' => 'JPG, PNG, WebP, PDF 파일만 지원합니다.',
        ]);

        $files = $request->file('files');
        $items = [];
        $fileNames = [];

        foreach ($files as $i => $file) {
            $key = (string) $i;
            $items[] = [
                'key' => $key,
                'data' => file_get_contents($file->getRealPath()),
                'media_type' => $file->getMimeType() ?: 'image/jpeg',
            ];
            $fileNames[$key] = $file->getClientOriginalName();
        }

        $batchResults = $this->ocrService->extractBatch($items);

        $results = [];
        foreach ($items as $item) {
            $key = $item['key'];
            $br = $batchResults[$key] ?? ['success' => false, 'error' => '처리 결과 없음'];
            if ($br['success']) {
                $results[] = [
                    'filename' => $fileNames[$key],
                    'success' => true,
                    'fields' => $br['fields'],
                    'tokens' => [
                        'input' => $br['input_tokens'] ?? 0,
                        'output' => $br['output_tokens'] ?? 0,
                    ],
                ];
            } else {
                $results[] = [
                    'filename' => $fileNames[$key],
                    'success' => false,
                    'error' => $br['error'] ?? '이미지 분석에 실패했습니다.',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => $results,
            'merged' => $this->mergeResults($results),
        ]);
    }

    public function ocrFromUrl(Request $request): JsonResponse
    {
        $request->validate([
            'urls' => 'required|array|max:10',
            'urls.*' => 'required|string',
        ], [
            'urls.required' => '파일 경로를 지정해주세요.',
            'urls.max' => '한 번에 최대 10장까지 가능합니다.',
        ]);

        $items = [];
        $pathMap = [];

        foreach ($request->input('urls') as $i => $s3Path) {
            $key = (string) $i;
            try {
                $imageData = \Illuminate\Support\Facades\Storage::disk('s3')->get($s3Path);
                if (!$imageData) {
                    throw new \RuntimeException('파일을 찾을 수 없습니다.');
                }
                $ext = strtolower(pathinfo($s3Path, PATHINFO_EXTENSION));
                $mediaType = match ($ext) {
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'pdf' => 'application/pdf',
                    default => 'image/jpeg',
                };
                $items[] = [
                    'key' => $key,
                    'data' => $imageData,
                    'media_type' => $mediaType,
                ];
                $pathMap[$key] = $s3Path;
            } catch (\Throwable $e) {
                Log::error('OCR S3 file load failed', ['path' => $s3Path, 'error' => $e->getMessage()]);
                $pathMap[$key] = $s3Path;
            }
        }

        $batchResults = !empty($items) ? $this->ocrService->extractBatch($items) : [];

        $results = [];
        foreach ($request->input('urls') as $i => $s3Path) {
            $key = (string) $i;
            $br = $batchResults[$key] ?? null;
            if ($br && $br['success']) {
                $results[] = [
                    'path' => $s3Path,
                    'success' => true,
                    'fields' => $br['fields'],
                    'tokens' => [
                        'input' => $br['input_tokens'] ?? 0,
                        'output' => $br['output_tokens'] ?? 0,
                    ],
                ];
            } else {
                $results[] = [
                    'path' => $s3Path,
                    'success' => false,
                    'error' => $br['error'] ?? '이미지 분석에 실패했습니다.',
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => $results,
            'merged' => $this->mergeResults($results),
        ]);
    }

    private function mergeResults(array $results): array
    {
        $merged = [
            'document_type' => null,
            'patient_name' => null,
            'patient_rrn' => null,
            'hospital_name' => null,
            'diagnosis' => null,
            'diagnosis_code' => null,
            'accident_date' => null,
            'treatment_start_date' => null,
            'treatment_end_date' => null,
            'admission_date' => null,
            'discharge_date' => null,
            'total_amount' => null,
            'patient_copay' => null,
            'department' => null,
            'doctor_name' => null,
            'hospital_phone' => null,
            'hospital_address' => null,
        ];

        foreach ($results as $result) {
            if (!($result['success'] ?? false) || !isset($result['fields'])) {
                continue;
            }
            foreach ($merged as $key => $value) {
                if ($value === null && isset($result['fields'][$key]) && $result['fields'][$key] !== null) {
                    $merged[$key] = $result['fields'][$key];
                }
            }
        }

        return $merged;
    }
}
