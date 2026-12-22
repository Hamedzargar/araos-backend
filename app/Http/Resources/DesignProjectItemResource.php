<?php

namespace App\Http\Resources;

use App\Enums\DesignPartStatus;
use App\Models\Admin;
use App\Support\DesignAccess;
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
        $actor = auth('admin-api')->user();
        $assignedAdmin = $this->assignedAdmin;
        $isAssignedToMe = $actor instanceof Admin && $this->assigned_admin_id === $actor->id;
        $canEdit = $actor instanceof Admin && DesignAccess::canEdit($actor, $this->resource);
        $canTake = $actor instanceof Admin && DesignAccess::canTake($actor, $this->resource);
        $canChangeAdmin = $actor instanceof Admin && DesignAccess::canAssign($actor);

        return array_merge(parent::toArray($request), [
            'part_key' => $partKey,
            'part_status' => $status->value,
            'part_status_label' => $status->label(),
            'part_action' => $status->action(),
            'assigned_admin_id' => $this->assigned_admin_id,
            'assigned_admin' => $assignedAdmin ? [
                'id' => $assignedAdmin->id,
                'full_name' => $assignedAdmin->first_name.' '.$assignedAdmin->last_name,
            ] : null,
            'is_assigned_to_me' => $isAssignedToMe,
            'can_take_task' => $canTake,
            'can_change_admin' => $canChangeAdmin,
            'can_edit' => $canEdit,
            'can_act' => $canEdit && $partKey !== null && $status !== DesignPartStatus::SupplierApproved,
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
