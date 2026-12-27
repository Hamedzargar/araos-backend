<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class StartProductionBatchAction
{
    public function execute(ProductionBatch $batch, ?int $actorId = null): ProductionBatch
    {
        if ($batch->status === ProductionBatchStatus::Started) {
            return $batch->fresh();
        }

        if ($batch->status !== ProductionBatchStatus::WaitingForStart) {
            throw ValidationException::withMessages([
                'status' => 'این بچ در وضعیت قابل شروع نیست.',
            ]);
        }

        $batch->update([
            'status' => ProductionBatchStatus::Started->value,
            'started_at' => $batch->started_at ?? now(),
        ]);

        $actor = $actorId ? Admin::find($actorId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('production.operations.manage', 'production.batches.manage'),
            NotificationCatalog::productionBatchStarted($batch, $actor),
            $actor,
        );

        return $batch->fresh();
    }
}
