<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Consistent API response envelope.
 *
 * Success: { "data": ..., "meta": {...} }   (meta only when meaningful, e.g. pagination)
 * Failure: { "error": { "code": "...", "message": "...", "details": {...} } }
 */
class ApiResponse
{
    public static function success(mixed $data = null, array $meta = []): JsonResponse
    {
        $payload = ['data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload);
    }

    public static function error(string $code, string $message, array $details = [], int $status = 400): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
            ],
        ], $status);
    }

    /**
     * Build pagination meta from a LengthAwarePaginator.
     */
    public static function paginationMeta(\Illuminate\Contracts\Pagination\LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}