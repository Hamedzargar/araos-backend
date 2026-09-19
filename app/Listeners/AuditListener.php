<?php

namespace App\Listeners;

use App\Events\AuditableEvent;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Always writes an audit_logs row for auditable events.
 *
 * - Runs synchronously (never queued) so the audit trail is never lost.
 * - Uses DB::afterCommit so the row is only written after the surrounding
 *   transaction commits (rollbacks leave no audit trail).
 * - Never throws: a failed audit write is logged, not fatal to the request.
 */
class AuditListener
{
    public function handle(AuditableEvent $event): void
    {
        try {
            DB::afterCommit(function () use ($event) {
                $this->write($event);
            });
        } catch (\Throwable $e) {
            Log::error('Failed to schedule audit write', [
                'action' => $event->action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function write(AuditableEvent $event): void
    {
        try {
            AuditLog::create([
                'actor_id' => $event->actor?->getKey(),
                'actor_type' => $event->actor ? get_class($event->actor) : null,
                'action' => $event->action,
                'subject_type' => $event->subject ? get_class($event->subject) : null,
                'subject_id' => $event->subject?->getKey(),
                'before' => $event->before,
                'after' => $event->after,
                'metadata' => $event->metadata,
            ]);
        } catch (\Throwable $e) {
            Log::error('Audit write failed', [
                'action' => $event->action,
                'error' => $e->getMessage(),
            ]);
        }
    }
}