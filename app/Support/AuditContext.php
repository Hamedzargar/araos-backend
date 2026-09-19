<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Resolves the current actor and request metadata for audit events.
 */
class AuditContext
{
    /**
     * The authenticated actor (web User or admin Admin), or null for system actions.
     */
    public static function actor(): ?Model
    {
        return auth('sanctum')->user() ?? auth('admin-api')->user();
    }

    /**
     * Request metadata captured at dispatch time (ip, user_agent, request_id).
     */
    public static function metadata(): array
    {
        $request = request();

        return array_filter([
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'request_id' => $request?->header('X-Request-Id'),
        ], fn ($value) => $value !== null);
    }
}