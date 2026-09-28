<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit log viewer. Super-admin only.
 *
 * Read-only: there are no create/update/delete endpoints for audit logs.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->validateFilters($request);

        $logs = $this->filteredQuery($request)
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            AuditLogResource::collection($logs),
            ApiResponse::paginationMeta($logs),
        );
    }

    public function show(AuditLog $auditLog): JsonResponse
    {
        return ApiResponse::success(new AuditLogResource($auditLog));
    }

    /**
     * Stream all matching rows as NDJSON (one JSON object per line).
     */
    public function export(Request $request): StreamedResponse
    {
        $this->validateFilters($request);

        $query = $this->filteredQuery($request)->orderByDesc('created_at');

        return response()->streamDownload(function () use ($query) {
            $query->chunk(500, function ($logs) {
                foreach ($logs as $log) {
                    echo json_encode($log->toArray(), JSON_UNESCAPED_UNICODE)."\n";
                }
            });
        }, 'audit-logs.ndjson', ['Content-Type' => 'application/x-ndjson']);
    }

    protected function validateFilters(Request $request): void
    {
        $request->validate([
            'actor_id' => ['sometimes', 'integer'],
            'action' => ['sometimes', 'string'],
            'subject_type' => ['sometimes', 'string'],
            'subject_id' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'q' => ['sometimes', 'string'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
    }

    protected function filteredQuery(Request $request): Builder
    {
        $query = AuditLog::query();

        if ($request->filled('actor_id')) {
            $query->where('actor_id', $request->integer('actor_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->string('action'));
        }

        if ($request->filled('subject_type')) {
            $query->where('subject_type', $request->string('subject_type'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->integer('subject_id'));
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->date('from'));
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->date('to')->endOfDay());
        }

        if ($request->filled('q')) {
            $q = $request->string('q');

            if (DB::connection()->getDriverName() === 'pgsql') {
                $query->whereRaw('metadata::text ILIKE ?', ["%{$q}%"]);
            } else {
                $query->where('metadata', 'like', "%{$q}%");
            }
        }

        return $query;
    }
}
