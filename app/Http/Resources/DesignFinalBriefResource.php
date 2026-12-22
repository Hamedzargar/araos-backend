<?php

namespace App\Http\Resources;

use App\Models\Admin;
use App\Support\DesignAccess;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DesignFinalBriefResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $actor = auth('admin-api')->user();
        $assignedAdmin = $this->assignedAdmin;
        $isAssignedToMe = $actor instanceof Admin && $this->assigned_admin_id === $actor->id;
        $canEdit = $actor instanceof Admin && DesignAccess::canEdit($actor, $this->resource);
        $canTake = $actor instanceof Admin && DesignAccess::canTake($actor, $this->resource);
        $canChangeAdmin = $actor instanceof Admin && DesignAccess::canAssign($actor);

        return [
            'id' => $this->id,
            'snapshots' => $this->snapshots,
            'notes' => $this->notes,
            'approved' => $this->approved_at !== null,
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
            'assigned_admin_id' => $this->assigned_admin_id,
            'assigned_admin' => $assignedAdmin ? [
                'id' => $assignedAdmin->id,
                'full_name' => $assignedAdmin->first_name.' '.$assignedAdmin->last_name,
            ] : null,
            'is_assigned_to_me' => $isAssignedToMe,
            'can_take_task' => $canTake,
            'can_change_admin' => $canChangeAdmin,
            'can_edit' => $canEdit,
            'can_act' => $canEdit,
            'files' => $this->getMedia('design')->map(fn ($media) => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
                'file_name' => $media->file_name,
            ]),
        ];
    }
}
