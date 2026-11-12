<?php

namespace App\Actions\Design;

use App\Enums\DesignControlStatus;
use App\Models\DesignFinalBrief;
use App\Models\DesignSnapshot;
use App\Models\InvoiceItem;
use App\Models\InvoiceItemComponent;
use App\Models\SupplyOrder;

/**
 * Freezes the design parts (mandatory / custom design / branding / brief) of an
 * invoice item into a new versioned snapshot. The supply orders for the item's
 * components point at the latest snapshot, so a design file replacement creates
 * a new version and the supplier re-approves it.
 */
class CreateDesignSnapshotAction
{
    public function execute(InvoiceItem $item, ?int $adminId = null): DesignSnapshot
    {
        $item->loadMissing(['components', 'designProject.finalBrief']);

        $version = (int) DesignSnapshot::query()
            ->where('invoice_item_id', $item->id)
            ->max('version') + 1;

        $snapshot = DesignSnapshot::create([
            'invoice_id' => $item->invoice_id,
            'invoice_item_id' => $item->id,
            'version' => $version,
            'status' => 'draft',
            'created_by' => $adminId,
        ]);

        foreach ($item->components as $component) {
            $part = $this->partFor($component);

            if ($part === null) {
                continue;
            }

            $snapshot->parts()->create([
                'part' => $part,
                'component_id' => $component->id,
                'files' => $this->files($component),
                'approved_at' => $component->approved_at,
            ]);
        }

        $brief = $item->designProject?->finalBrief;

        if ($brief) {
            $snapshot->parts()->create([
                'part' => 'brief',
                'component_id' => null,
                'files' => $this->files($brief),
                'description' => $brief->notes ?? ($brief->snapshots['brief_description'] ?? null),
                'approved_at' => $brief->approved_at,
            ]);
        }

        $snapshot->update(['status' => $this->status($snapshot)]);

        SupplyOrder::query()
            ->whereIn('invoice_item_component_id', $item->components->pluck('id'))
            ->update(['design_snapshot_id' => $snapshot->id]);

        return $snapshot->fresh('parts');
    }

    protected function partFor(InvoiceItemComponent $component): ?string
    {
        if ($component->is_branding) {
            return 'branding';
        }

        if ($component->is_custom_print) {
            return 'custom_design';
        }

        if ($component->design_control_status === DesignControlStatus::Substituted
            || $component->is_cloud) {
            return 'needs_file';
        }

        return null;
    }

    /**
     * @return array<int, array{id: int, url: string, file_name: string}>
     */
    protected function files(InvoiceItemComponent|DesignFinalBrief $model): array
    {
        return $model->getMedia('design')->map(fn ($media) => [
            'id' => $media->getKey(),
            'url' => $media->getUrl(),
            'file_name' => $media->file_name,
        ])->values()->all();
    }

    protected function status(DesignSnapshot $snapshot): string
    {
        $parts = $snapshot->parts()->get();

        if ($parts->isEmpty()) {
            return 'approved';
        }

        return $parts->every(fn ($part) => $part->approved_at !== null)
            ? 'approved'
            : 'draft';
    }
}
