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
        return UnitOfMeasureResource::collection(UnitOfMeasure::orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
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
}
