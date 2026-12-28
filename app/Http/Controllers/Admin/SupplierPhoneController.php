<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierPhoneRequest;
use App\Http\Requests\Supplier\UpdateSupplierPhoneRequest;
use App\Http\Resources\SupplierPhoneResource;
use App\Models\Supplier;
use App\Models\SupplierPhone;
use App\Support\ApiResponse;
use App\Support\SupplierProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierPhoneController extends Controller
{
    public function index(Supplier $supplier): AnonymousResourceCollection
    {
        $this->authorize('view', $supplier);

        return SupplierPhoneResource::collection($supplier->phones()->orderByDesc('is_default')->orderBy('id')->get());
    }

    public function store(StoreSupplierPhoneRequest $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $data = $request->validated();
        $isDefault = (bool) ($data['is_default'] ?? false) || $supplier->phones()->doesntExist();

        if ($isDefault) {
            $supplier->phones()->update(['is_default' => false]);
        }

        $phone = $supplier->phones()->create([
            'type' => $data['type'],
            'number' => $data['number'],
            'extension' => $data['extension'] ?? null,
            'label' => $data['label'] ?? null,
            'is_default' => $isDefault,
        ]);

        (new SupplierProfileCompleteness)->sync($supplier);

        return ApiResponse::success(new SupplierPhoneResource($phone), [], 201);
    }

    public function update(UpdateSupplierPhoneRequest $request, Supplier $supplier, SupplierPhone $phone): JsonResponse
    {
        $this->authorize('update', $supplier);
        $this->assertBelongs($supplier, $phone);

        $data = $request->validated();

        if (array_key_exists('is_default', $data) && $data['is_default']) {
            $supplier->phones()->whereKeyNot($phone->id)->update(['is_default' => false]);
        }

        $phone->update($data);

        if ($supplier->phones()->where('is_default', true)->doesntExist()) {
            $supplier->phones()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        (new SupplierProfileCompleteness)->sync($supplier);

        return ApiResponse::success(new SupplierPhoneResource($phone->fresh()));
    }

    public function destroy(Supplier $supplier, SupplierPhone $phone): JsonResponse
    {
        $this->authorize('update', $supplier);
        $this->assertBelongs($supplier, $phone);

        $wasDefault = $phone->is_default;
        $phone->delete();

        if ($wasDefault) {
            $supplier->phones()->orderBy('id')->first()?->update(['is_default' => true]);
        }

        (new SupplierProfileCompleteness)->sync($supplier);

        return response()->json(null, 204);
    }

    private function assertBelongs(Supplier $supplier, SupplierPhone $phone): void
    {
        abort_unless($phone->supplier_id === $supplier->id, 404);
    }
}
