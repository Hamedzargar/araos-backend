<?php

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Marks a model as auditable and exposes its audit history.
 *
 * Models using this trait are observed (see AppServiceProvider) so every
 * create/update/delete dispatches a domain event; the AuditListener writes
 * the corresponding append-only audit_logs row.
 */
trait HasAuditLog
{
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject');
    }
}