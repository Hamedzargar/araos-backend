<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->contactName(),
            'organization_name' => $this->customer?->legal_name,
            'customer_id' => $this->customer_id,
            'customer_user_id' => $this->customer_user_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
            ] : null),
            'organizational_unit' => $this->customerUser?->organizational_unit?->value,
            'organizational_unit_label' => $this->customerUser?->organizational_unit?->label(),
            'organizational_position' => $this->customerUser?->organizational_position?->value,
            'organizational_position_label' => $this->customerUser?->organizational_position?->label(),
            'phone' => $this->customerUser?->user?->phone_number,
            'email' => $this->customerUser?->user?->email,
            'input_source' => $this->whenLoaded('inputSource', fn () => $this->inputSource ? [
                'id' => $this->inputSource->id,
                'name' => $this->inputSource->name,
            ] : null),
            'industry' => $this->customer?->industry?->value,
            'industry_label' => $this->customer?->industry?->label(),
            'admin_id' => $this->admin_id,
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? [
                'id' => $this->admin->id,
                'full_name' => trim($this->admin->first_name.' '.$this->admin->last_name),
                'email' => $this->admin->email,
            ] : null),
            'stage' => $this->stage?->value,
            'stage_label' => $this->stage?->label(),
            'pool' => $this->pool?->value,
            'pool_label' => $this->pool?->label(),
            'score' => $this->score,
            'level' => $this->level()->value,
            'level_label' => $this->level()->label(),
            'completion_percent' => $this->completionPercent(),
            'deadline' => JalaliDate::toJalaliDateTime($this->deadline),
            'is_outbound' => $this->is_outbound,
            'order_size' => $this->order_size?->value,
            'order_size_label' => $this->order_size?->label(),
            'total_budget' => $this->total_budget !== null ? (float) $this->total_budget : null,
            'purchase_volume' => $this->purchase_volume !== null ? (float) $this->purchase_volume : null,
            'purchase_intent' => $this->purchase_intent?->value,
            'purchase_intent_label' => $this->purchase_intent?->label(),
            'lead_goal' => $this->lead_goal,
            'occasion' => $this->occasion,
            'time_lead_needs_to_order' => $this->time_lead_needs_to_order,
            'preferred_interaction_type' => $this->preferred_interaction_type?->value,
            'interaction_status' => $this->interaction_status,
            'showroom_slot_id' => $this->showroom_slot_id,
            'customer_site_suggested_date' => JalaliDate::toJalaliDate($this->customer_site_suggested_date),
            'customer_site_suggested_time' => $this->customer_site_suggested_time,
            'customer_site_address' => $this->customer_site_address,
            'customer_site_address_id' => $this->customer_site_address_id,
            'pre_invoice_code' => $this->pre_invoice_code,
            'sla_minutes' => $this->sla_minutes,
            'milestones' => $this->milestones(),
            'bundles' => $this->whenLoaded('bundles', fn () => $this->bundles->map(fn ($item) => [
                'id' => $item->id,
                'bundle_id' => $item->bundle_id,
                'bundle' => $item->relationLoaded('bundle') && $item->bundle ? [
                    'id' => $item->bundle->id,
                    'name' => $item->bundle->name,
                ] : null,
                'quantity' => (float) $item->quantity,
                'bundle_needed_date' => JalaliDate::toJalaliDate($item->bundle_needed_date),
            ])),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
