<?php

namespace App\Http\Resources;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\JalaliDate;


class ApprovalRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'approvable_type' => $this->approvable_type,
            'approvable_id' => $this->approvable_id,
            'approvable' => $this->whenLoaded('approvable', function () {
                if ($this->approvable instanceof Supplier) {
                    return new SupplierResource($this->approvable);
                }

                return $this->approvable;
            }),
            'request_code' => $this->request_code,
            'context' => $this->context,
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', function () {
                return $this->department ? [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                    'slug' => $this->department->slug,
                ] : null;
            }),
            'request_type' => $this->request_type,
            'status' => $this->status->value,
            'created_by' => $this->created_by,
            'steps' => $this->whenLoaded('steps', function () {
                $fieldsByOrder = [];

                foreach (config('approvals.'.$this->context.'.steps', []) as $step) {
                    $fieldsByOrder[$step['order']] = $step['fields'] ?? [];
                }

                return $this->steps->map(fn ($step) => array_merge(
                    (new ApprovalRequestStepResource($step))->resolve(),
                    ['fields' => $fieldsByOrder[$step->step_order] ?? []],
                ));
            }),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at,),
        ];
    }
}
