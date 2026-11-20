<?php

namespace App\Actions\Supply;

use App\Enums\DelayCause;
use App\Models\OperationDecision;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;

/**
 * Creates (or refreshes) the pending operation decision for a control event.
 * The operations team then completes it via the operation-decision endpoint.
 */
class RecordOperationDecisionEventAction
{
    public function execute(
        SupplyOrder|ProductionBatch $source,
        DelayCause $cause,
        int $delayedQuantity,
        ?int $invoiceId = null,
    ): OperationDecision {
        $pending = OperationDecision::query()
            ->where('source_type', $source::class)
            ->where('source_id', $source->getKey())
            ->whereNull('decided_at')
            ->latest('id')
            ->first();

        if ($pending !== null) {
            $pending->update([
                'invoice_id' => $invoiceId ?? $pending->invoice_id,
                'delay_cause' => $cause->value,
                'delayed_quantity' => $delayedQuantity,
            ]);

            return $pending->fresh();
        }

        return OperationDecision::create([
            'invoice_id' => $invoiceId ?? $this->invoiceId($source),
            'source_type' => $source::class,
            'source_id' => $source->getKey(),
            'delay_cause' => $cause->value,
            'delayed_quantity' => $delayedQuantity,
            'supply_decision' => 'none',
        ]);
    }

    protected function invoiceId(SupplyOrder|ProductionBatch $source): ?int
    {
        if ($source instanceof SupplyOrder) {
            return $source->invoice_id;
        }

        return $source->invoiceItem?->invoice_id;
    }
}
