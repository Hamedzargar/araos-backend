<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\StoreSupplierWorkAreaRequest;
use App\Http\Requests\Supplier\UpdateSupplierWorkAreaRequest;
use App\Http\Resources\SupplierWorkAreaResource;
use App\Models\Supplier;
use App\Models\SupplierWorkArea;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * Non-hierarchical work-area taxonomy (name + slug) shared by suppliers,
 * modelled after product tags.
 */
class SupplierWorkAreaController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Supplier::class);

        return SupplierWorkAreaResource::collection(SupplierWorkArea::orderBy('name')->get());
    }

    public function store(StoreSupplierWorkAreaRequest $request): JsonResponse
    {
        $this->authorize('create', Supplier::class);

        $data = $request->validated();
        $data['slug'] = Slug::unique($this->resolveSlug($data), 'work_areas');

        $area = SupplierWorkArea::create($data);

        return response()->json([
            'message' => 'حوزه کاری ایجاد شد',
            'work_area' => new SupplierWorkAreaResource($area),
        ], 201);
    }

    public function update(UpdateSupplierWorkAreaRequest $request, SupplierWorkArea $workArea): JsonResponse
    {
        $this->authorize('updateAny', Supplier::class);

        $data = $request->validated();

        if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
            $data['slug'] = Slug::unique(
                $this->resolveSlug($data, $workArea),
                'work_areas',
                'slug',
                $workArea->id,
            );
        }

        $workArea->update($data);

        return response()->json([
            'message' => 'حوزه کاری به‌روزرسانی شد',
            'work_area' => new SupplierWorkAreaResource($workArea),
        ]);
    }

    public function destroy(SupplierWorkArea $workArea): JsonResponse
    {
        $this->authorize('deleteAny', Supplier::class);

        $workArea->delete();

        return response()->json(['message' => 'حوزه کاری حذف شد']);
    }

    private function resolveSlug(array $data, ?SupplierWorkArea $workArea = null): string
    {
        $base = $data['slug'] ?? null;

        if (empty($base)) {
            $base = Str::slug($data['name'] ?? $workArea?->name ?? '');
        }

        return $base ?: 'work-area';
    }
}
