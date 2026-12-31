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
            'files' => 'required|array|max:10',
            'files.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ], [
            'files.required' => '이미지 파일을 첨부해주세요.',
            'files.max' => '한 번에 최대 10장까지 가능합니다.',
            'files.*.max' => '파일 크기는 10MB 이하여야 합니다.',
            'files.*.mimes' => 'JPG, PNG, WebP, PDF 파일만 지원합니다.',
        ]);

        $results = [];

        foreach ($request->file('files') as $file) {
            try {
                $imageData = file_get_contents($file->getRealPath());
                $mediaType = $file->getMimeType() ?: 'image/jpeg';

                $extraction = $this->ocrService->extractFromImageData($imageData, $mediaType);
                $results[] = [
                    'filename' => $file->getClientOriginalName(),
                    'success' => true,
                    'fields' => $extraction['fields'],
                    'tokens' => [
                        'input' => $extraction['input_tokens'],
                        'output' => $extraction['output_tokens'],
                    ],
                ];
            } catch (\Throwable $e) {
                Log::error('OCR file extraction failed', [
                    'filename' => $file->getClientOriginalName(),
                    'error' => $e->getMessage(),
                ]);
                $results[] = [
                    'filename' => $file->getClientOriginalName(),
                    'success' => false,
                    'error' => '이미지 분석에 실패했습니다.',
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

        $results = [];

        foreach ($request->input('urls') as $s3Path) {
            try {
                $extraction = $this->ocrService->extractFromS3Path($s3Path);
                $results[] = [
                    'path' => $s3Path,
                    'success' => true,
                    'fields' => $extraction['fields'],
                    'tokens' => [
                        'input' => $extraction['input_tokens'],
                        'output' => $extraction['output_tokens'],
                    ],
                ];
            } catch (\Throwable $e) {
                Log::error('OCR S3 extraction failed', [
                    'path' => $s3Path,
                    'error' => $e->getMessage(),
                ]);
                $results[] = [
                    'path' => $s3Path,
                    'success' => false,
                    'error' => '이미지 분석에 실패했습니다.',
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
