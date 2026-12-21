<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\HospitalReservation;
use App\Models\PartnerHospital;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentReservationController extends Controller
{
    public function hospitals(Request $request): JsonResponse
    {
        $agent = auth()->user()->agent;
        $branchIds = $agent ? $agent->branches()->pluck('branch.branch_id')->toArray() : [];

        $query = PartnerHospital::where('is_active', true)
            ->where('is_deleted', true)
            ->where('reservation_enabled', true);

        if (!empty($branchIds)) {
            $query->where(function ($q) use ($branchIds) {
                $q->whereIn('branch_id', $branchIds)->orWhereNull('branch_id');
            });
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('hospital_name', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('specialties', 'like', "%{$search}%");
            });
        }

        $hospitals = $query->select([
            'hospital_id', 'hospital_name', 'address', 'detailed_address',
            'contact_phone', 'business_hours', 'introduction', 'specialties',
            'thumbnail_path', 'image_path', 'schedule_config',
        ])->orderBy('hospital_name')->get();

        return response()->json(['success' => true, 'data' => $hospitals]);
    }

    public function hospitalDetail(int $id): JsonResponse
    {
        $hospital = PartnerHospital::where('hospital_id', $id)
            ->where('is_active', true)
            ->where('is_deleted', true)
            ->with('images')
            ->firstOrFail();

        return response()->json(['success' => true, 'data' => $hospital]);
    }

    public function availableSlots(Request $request, int $id): JsonResponse
    {
        $request->validate(['date' => 'required|date|after_or_equal:today']);

        $hospital = PartnerHospital::where('hospital_id', $id)
            ->where('is_active', true)
            ->where('is_deleted', true)
            ->firstOrFail();

        $date = $request->input('date');
        $slots = $hospital->generateSlots($date);

        $bookedTimes = HospitalReservation::where('hospital_id', $id)
            ->where('reservation_date', $date)
            ->whereIn('status', ['pending', 'confirmed'])
            ->pluck('reservation_time')
            ->toArray();

        $available = array_values(array_filter($slots, fn($s) => !in_array($s, $bookedTimes)));

        if ($date === now()->format('Y-m-d')) {
            $currentTime = now()->format('H:i');
            $available = array_values(array_filter($available, fn($s) => $s > $currentTime));
        }

        return response()->json(['success' => true, 'data' => $available]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hospital_id' => 'required|integer|exists:partner_hospital,hospital_id',
            'customer_id' => 'nullable|integer|exists:customer,customer_id',
            'patient_name' => 'required|string|max:50',
            'patient_phone' => 'required|string|max:20',
            'reservation_date' => 'required|date|after_or_equal:today',
            'reservation_time' => 'required|string|max:10',
            'memo' => 'nullable|string|max:2000',
        ]);

        $existing = HospitalReservation::where('hospital_id', $validated['hospital_id'])
            ->where('reservation_date', $validated['reservation_date'])
            ->where('reservation_time', $validated['reservation_time'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => '해당 시간에 이미 예약이 있습니다.',
            ], 422);
        }

        $agent = auth()->user()->agent;

        $reservation = HospitalReservation::create([
            ...$validated,
            'reservation_type' => 'hospital',
            'agent_id' => $agent?->agent_id,
        ]);

        return response()->json([
            'success' => true,
            'data' => $reservation->load('hospital:hospital_id,hospital_name,address,contact_phone'),
            'message' => '예약이 접수되었습니다.',
        ], 201);
    }

    public function myReservations(Request $request): JsonResponse
    {
        $agent = auth()->user()->agent;
        if (!$agent) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $query = HospitalReservation::where('agent_id', $agent->agent_id)
            ->with(['hospital:hospital_id,hospital_name,address,contact_phone', 'customer:customer_id,name,phone']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $reservations = $query->orderByDesc('reservation_date')
            ->orderByDesc('reservation_time')
            ->paginate($request->input('per_page', 20));

        return response()->json(['success' => true, 'data' => $reservations]);
    }

    public function cancel(int $id): JsonResponse
    {
        $agent = auth()->user()->agent;

        $reservation = HospitalReservation::where('reservation_id', $id)
            ->where('agent_id', $agent?->agent_id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->firstOrFail();

        $reservation->update(['status' => 'cancelled']);

        return response()->json([
            'success' => true,
            'message' => '예약이 취소되었습니다.',
        ]);
    }
}
