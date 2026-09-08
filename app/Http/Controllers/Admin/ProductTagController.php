<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductTagResource;
use App\Models\ProductTag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ProductTagController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ProductTagResource::collection(ProductTag::orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $tag = ProductTag::create(['name' => $data['name'], 'slug' => Str::slug($data['name'])]);

        return response()->json([
            'message' => 'برچسب محصول ایجاد شد',
            'tag' => new ProductTagResource($tag),
        ], 201);
    }

    public function destroy(ProductTag $tag): JsonResponse
    {
        $tag->delete();

        return response()->json(['message' => 'برچسب محصول حذف شد']);
    }
}
