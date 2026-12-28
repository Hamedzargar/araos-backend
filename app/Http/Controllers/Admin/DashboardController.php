<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardLayoutService;
use App\Support\ApiResponse;
use App\Support\DashboardWidgetCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Resolved dashboard layout for the acting admin.
     */
    public function show(Request $request, DashboardLayoutService $layouts): JsonResponse
    {
        return ApiResponse::success($layouts->resolveForAdmin($request->user()));
    }

    /**
     * Dashboard widget catalog (authoritative for save validation).
     */
    public function catalog(): JsonResponse
    {
        return ApiResponse::success(
            ['widgets' => DashboardWidgetCatalog::widgets()],
            ['spans' => DashboardWidgetCatalog::spans()],
        );
    }
}
