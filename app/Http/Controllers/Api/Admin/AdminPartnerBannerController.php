<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartnerBanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminPartnerBannerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PartnerBanner::with('partner:partner_id,name')
            ->withCount('submissions')
            ->orderBy('sort_order')
            ->orderByDesc('partner_banner_id');

        if ($request->filled('partner_id')) {
            $query->where('partner_id', $request->partner_id);
        }

        $banners = $query->get();

        return response()->json(['data' => $banners]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'partner_id' => 'required|integer|exists:partner,partner_id',
            'title' => 'required|string|max:200',
            'image' => 'required|image|max:5120',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $path = $request->file('image')->store('partner-banners', 's3');

        $banner = PartnerBanner::create([
            'partner_id' => $request->partner_id,
            'title' => $request->title,
            'image_path' => $path,
            'sort_order' => $request->sort_order ?? 0,
            'is_active' => $request->boolean('is_active', true),
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
        ]);

        $banner->load('partner:partner_id,name');

        return response()->json(['data' => $banner], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $banner = PartnerBanner::findOrFail($id);

        $request->validate([
            'partner_id' => 'sometimes|integer|exists:partner,partner_id',
            'title' => 'sometimes|string|max:200',
            'image' => 'sometimes|image|max:5120',
            'sort_order' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        if ($request->hasFile('image')) {
            if ($banner->image_path) {
                Storage::disk('s3')->delete($banner->image_path);
            }
            $banner->image_path = $request->file('image')->store('partner-banners', 's3');
        }

        $fields = ['partner_id', 'title', 'sort_order', 'start_date', 'end_date'];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $banner->{$field} = $request->{$field};
            }
        }

        if ($request->has('is_active')) {
            $banner->is_active = $request->boolean('is_active');
        }

        $banner->save();
        $banner->load('partner:partner_id,name');

        return response()->json(['data' => $banner]);
    }

    public function destroy(int $id): JsonResponse
    {
        $banner = PartnerBanner::findOrFail($id);

        if ($banner->image_path) {
            Storage::disk('s3')->delete($banner->image_path);
        }

        $banner->delete();

        return response()->json(['message' => '삭제되었습니다.']);
    }
}
