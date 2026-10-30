<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only forensic audit log.
 *
 * Rows are never updated or deleted. The model enforces this at the
 * Eloquent level so no caller can accidentally mutate history.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $guarded = [];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'metadata' => 'array',
        'created_at' => JalaliDateTime::class,
    ];

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Audit logs are append-only.
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new \LogicException('Audit logs are append-only and cannot be updated.');
    }

    /**
     * Audit logs are append-only.
     */
    public function delete(): ?bool
    {
        throw new \LogicException('Audit logs are append-only and cannot be deleted.');
    }
}
