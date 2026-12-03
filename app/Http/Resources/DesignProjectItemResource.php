<?php

namespace App\Http\Resources;

use App\Enums\DesignPartStatus;
use Illuminate\Http\Request;

/**
 * A design-project component row: the shared component payload plus the row's
 * server-derived checklist part membership, status and action. Keeps the part
 * derivation out of the frontend (and out of the shared component resource).
 */
class DesignProjectItemResource extends InvoiceItemComponentResource
{
    public function toArray(Request $request): array
    {
        $status = $this->designPartStatus();
        $partKey = $this->designPartKey();

        return array_merge(parent::toArray($request), [
            'part_key' => $partKey,
            'part_status' => $status->value,
            'part_status_label' => $status->label(),
            'part_action' => $status->action(),
            'can_act' => $partKey !== null && $status !== DesignPartStatus::SupplierApproved,
            'files' => $this->designFiles(),
        ]);
    }

    /**
     * Design files attached to the row. Each file links to the frozen product
     * file it replaces (`snapshot_file_id`) and carries that file's read-only
     * title (null when the media is not tied to a product file).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function designFiles(): array
    {
        $titles = collect($this->snapshots['files'] ?? [])
            ->mapWithKeys(fn ($file) => [(int) $file['id'] => $file['title'] ?? null]);

        return $this->getMedia('design')->map(function ($media) use ($titles) {
            $snapshotFileId = $media->getCustomProperty('snapshot_file_id');
            $snapshotFileId = $snapshotFileId !== null ? (int) $snapshotFileId : null;

            return [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
                'file_name' => $media->file_name,
                'snapshot_file_id' => $snapshotFileId,
                'title' => $snapshotFileId !== null ? $titles->get($snapshotFileId) : null,
            ];
        })->values()->all();
    }
}
