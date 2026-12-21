<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Traits\BranchFilterable;
use App\Models\HospitalReservation;
use App\Services\ReservationNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReservationController extends Controller
{
    use BranchFilterable;

    public function __construct(private ReservationNotifier $notifier)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = HospitalReservation::with(['hospital', 'healthCenter']);

        $branchId = $this->resolveBranchId($request);
        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->whereHas('hospital', fn ($hq) => $hq->where('branch_id', $branchId))
                  ->orWhereHas('healthCenter', fn ($cq) => $cq->where('branch_id', $branchId));
            });
        }

        // 정렬
        $sortField = $request->get('sort_by', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');

        if (in_array($sortField, ['created_at', 'reservation_date', 'status'])) {
            $query->orderBy($sortField, $sortDirection === 'asc' ? 'asc' : 'desc');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('reservation_type')) {
            $query->where('reservation_type', $request->input('reservation_type'));
        }

        if ($request->filled('date')) {
            $query->where('reservation_date', $request->input('date'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                  ->orWhere('patient_phone', 'like', "%{$search}%");
            });
        }

        $reservations = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'success' => true,
            'data' => $reservations,
        ]);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $query = HospitalReservation::with(['hospital', 'healthCenter', 'agent']);

        $branchId = $this->resolveBranchId($request);
        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->whereHas('hospital', fn ($hq) => $hq->where('branch_id', $branchId))
                  ->orWhereHas('healthCenter', fn ($cq) => $cq->where('branch_id', $branchId));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('reservation_type')) {
            $query->where('reservation_type', $request->input('reservation_type'));
        }
        if ($request->filled('date')) {
            $query->where('reservation_date', $request->input('date'));
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                  ->orWhere('patient_phone', 'like', "%{$search}%");
            });
        }

        $reservations = $query->orderBy('reservation_date', 'desc')->get();

        $statusMap = ['pending' => '대기', 'confirmed' => '확정', 'completed' => '완료', 'cancelled' => '취소'];

        $filename = '예약관리_' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($reservations, $statusMap) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['No', '유형', '병원/센터명', '환자명', '전화번호', '예약일', '시간', '상태', '메모', '담당 설계사', '등록일']);

            foreach ($reservations as $i => $r) {
                $placeName = $r->reservation_type === 'hospital'
                    ? ($r->hospital?->hospital_name ?? '-')
                    : ($r->healthCenter?->center_name ?? '-');

                fputcsv($handle, [
                    $i + 1,
                    $r->reservation_type === 'hospital' ? '병원' : '검진센터',
                    $placeName,
                    $r->patient_name,
                    $r->patient_phone,
                    $r->reservation_date?->format('Y-m-d'),
                    $r->reservation_time,
                    $statusMap[$r->status] ?? $r->status,
                    $r->memo ?? '',
                    $r->agent?->name ?? '',
                    $r->created_at?->format('Y-m-d H:i'),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,cancelled,completed',
        ]);

        $reservation = HospitalReservation::findOrFail($id);
        $reservation->update(['status' => $validated['status']]);

        $this->notifier->onStatusChanged($reservation->load(['hospital', 'healthCenter']), $validated['status']);

        return response()->json([
            'success' => true,
            'data' => $reservation,
        ]);
    }
}
