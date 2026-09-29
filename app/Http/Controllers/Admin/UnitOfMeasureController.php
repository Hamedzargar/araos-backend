<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UnitOfMeasureResource;
use App\Models\UnitOfMeasure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UnitOfMeasureController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', UnitOfMeasure::class);

        return UnitOfMeasureResource::collection(UnitOfMeasure::orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', UnitOfMeasure::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:50'],
        ]);

        $uom = UnitOfMeasure::create($data);

        return response()->json([
            'message' => 'واحد اندازه‌گیری ایجاد شد',
            'uom' => new UnitOfMeasureResource($uom),
        ], 201);
    }

    public function update(Request $request, UnitOfMeasure $uom): JsonResponse
    {
        $this->authorize('update', $uom);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:50'],
        ]);

        $uom->update($data);

        return response()->json([
            'message' => 'واحد اندازه‌گیری به‌روزرسانی شد',
            'uom' => new UnitOfMeasureResource($uom),
        ]);
    }

    public function destroy(UnitOfMeasure $uom): JsonResponse
    {
        $this->authorize('delete', $uom);

        $uom->delete();

        return response()->json(['message' => 'واحد اندازه‌گیری حذف شد']);
    }
}
