<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\BuildOrderQualificationAction;
use App\Actions\Production\SaveOrderQualificationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\SaveOrderQualificationRequest;
use App\Models\Invoice;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class OrderQualificationController extends Controller
{
    public function show(Invoice $invoice): JsonResponse
    {
        return ApiResponse::success([
            'qualification' => (new BuildOrderQualificationAction)->execute($invoice),
        ]);
    }

    public function store(SaveOrderQualificationRequest $request, Invoice $invoice): JsonResponse
    {
        $qualification = (new SaveOrderQualificationAction)->execute(
            $invoice,
            $request->validated()['answers'],
            auth('admin-api')->id(),
        );

        return ApiResponse::success(['qualification' => $qualification]);
    }
}
