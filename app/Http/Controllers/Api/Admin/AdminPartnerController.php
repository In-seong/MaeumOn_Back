<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPartnerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $admin = $request->user()->admin;

        $query = Partner::withCount('banners', 'submissions')
            ->orderByDesc('partner_id');

        if ($admin && $admin->isPartner()) {
            $query->where('account_id', $request->user()->account_id);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $admin = $request->user()->admin;
        if ($admin && $admin->isPartner()) {
            return response()->json(['message' => '권한이 없습니다.'], 403);
        }

        $request->validate([
            'name' => 'required|string|max:100',
            'contact_name' => 'nullable|string|max:50',
            'contact_phone' => 'nullable|string|max:20',
            'callback_phone' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
        ]);

        $partner = Partner::create([
            'name' => $request->name,
            'contact_name' => $request->contact_name,
            'contact_phone' => $request->contact_phone,
            'callback_phone' => $request->callback_phone,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json(['data' => $partner], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $admin = $request->user()->admin;
        if ($admin && $admin->isPartner()) {
            return response()->json(['message' => '권한이 없습니다.'], 403);
        }

        $partner = Partner::findOrFail($id);

        $request->validate([
            'name' => 'sometimes|string|max:100',
            'contact_name' => 'nullable|string|max:50',
            'contact_phone' => 'nullable|string|max:20',
            'callback_phone' => 'nullable|string|max:20',
            'is_active' => 'nullable|boolean',
        ]);

        $partner->update($request->only([
            'name', 'contact_name', 'contact_phone', 'callback_phone',
        ]));

        if ($request->has('is_active')) {
            $partner->is_active = $request->boolean('is_active');
            $partner->save();
        }

        return response()->json(['data' => $partner]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $admin = $request->user()->admin;
        if ($admin && $admin->isPartner()) {
            return response()->json(['message' => '권한이 없습니다.'], 403);
        }

        $partner = Partner::findOrFail($id);
        $partner->delete();

        return response()->json(['message' => '삭제되었습니다.']);
    }
}
