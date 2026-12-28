<?php

namespace App\Http\Resources;

use App\Models\Admin;
use App\Support\JalaliDate;
use App\Support\LeadAccess;
use App\Support\LeadOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // sady: آخرین تخصیص فعال یا آخرین تخصیص برای نمایش مهلت SLA
        $slaAssignment = $this->relationLoaded('assignments')
            ? ($this->assignments->firstWhere('released_at', null) ?? $this->assignments->first())
            : null;
        // sady: در Funnel 3 تایمر فقط بعد از «حضور یافت» (وقتی deadline ست شده) نمایش داده می‌شود

        return [
            'id' => $this->id,
            'full_name' => $this->contactName(),
            'organization_name' => $this->customer?->trade_name ?? $this->customer?->legal_name,
            'customer_id' => $this->customer_id,
            'customer_user_id' => $this->customer_user_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
                'trade_name' => $this->customer->trade_name,
            ] : null),
            'organizational_unit' => $this->customerUser?->organizational_unit,
            'organizational_unit_label' => LeadOptions::label('organizational_unit', $this->customerUser?->organizational_unit),
            'organizational_position' => $this->customerUser?->organizational_position,
            'organizational_position_label' => LeadOptions::label('organizational_position', $this->customerUser?->organizational_position),
            'phone' => $this->customerUser?->user?->phone_number,
            'phone_type' => $this->primaryPhone()?->type,
            'phone_type_label' => CustomerUserPhoneResource::labelFor($this->primaryPhone()?->type),
            'phone_extension' => $this->primaryPhone()?->extension,
            'phones' => $this->whenLoaded('customerUser', fn () => $this->customerUser?->relationLoaded('phones')
                ? CustomerUserPhoneResource::collection($this->customerUser->phones)
                : null),
            'email' => $this->customerUser?->user?->email,
            'input_source' => $this->whenLoaded('inputSource', fn () => $this->inputSource ? [
                'id' => $this->inputSource->id,
                'name' => $this->inputSource->name,
            ] : null),
            'industry' => $this->customer?->industry,
            'industry_label' => LeadOptions::label('industry', $this->customer?->industry),
            'admin_id' => $this->admin_id,
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? [
                'id' => $this->admin->id,
                'full_name' => trim($this->admin->first_name.' '.$this->admin->last_name),
                'email' => $this->admin->email,
            ] : null),
            'can_take' => $this->canTake($request),
            'can_assign' => $this->canAssign($request),
            'can_manage' => $this->canManage($request),
            'stage' => $this->stage?->value,
            'stage_label' => $this->stage?->label(),
            // sady: مهلت SLA و دلیل آزادسازی آخرین تخصیص
            'sla_deadline' => $slaAssignment?->deadline?->toIso8601String(),
            'sla_released_reason' => $slaAssignment?->released_reason,
            'sla_minutes' => $slaAssignment?->sla_minutes,
            'pool' => $this->pool?->value,
            'pool_label' => $this->pool?->label(),
            'score' => $this->score,
            'level' => $this->level()->value,
            'level_label' => $this->level()->label(),
            'completion_percent' => $this->completionPercent(),
            'lead_type' => $this->lead_type,
            'lead_type_label' => LeadOptions::label('lead_type', $this->lead_type),
            'interaction_type' => $this->interaction_type,
            'interaction_type_label' => LeadOptions::label('interaction_type', $this->interaction_type),
            'connection_type' => $this->connection_type,
            'connection_type_label' => LeadOptions::label('connection_type', $this->connection_type),
            'request_category' => $this->whenLoaded('leadCategory', fn () => $this->leadCategory ? [
                'id' => $this->leadCategory->id,
                'name' => $this->leadCategory->name,
            ] : null),
            'request_title' => $this->request_title,
            'referrer_name' => $this->referrer_name,
            'referrer_phone' => $this->referrer_phone,
            'other_channel_name' => $this->other_channel_name,
            'lead_code' => $this->lead_code,
            'created_by' => $this->created_by,
            'total_budget' => $this->total_budget !== null ? (float) $this->total_budget : null,
            'purchase_volume' => $this->purchase_volume !== null ? (float) $this->purchase_volume : null,
            'purchase_intent' => $this->purchase_intent,
            'purchase_intent_label' => LeadOptions::label('purchase_intent', $this->purchase_intent),
            'order_size' => $this->order_size,
            'order_size_label' => LeadOptions::label('order_size', $this->order_size),
            'other_values' => $this->other_values ?? [],
            'showroom_slot_id' => $this->showroom_slot_id,
            'customer_site_suggested_date' => JalaliDate::toJalaliDate($this->customer_site_suggested_date),
            'customer_site_suggested_time' => $this->customer_site_suggested_time,
            'customer_site_address' => $this->customer_site_address,
            'customer_site_address_id' => $this->customer_site_address_id,
            'next_action' => $this->nextAction(),
            'shop_data_complete' => $this->shopDataComplete(),
            'can_create_pre_invoice' => $this->stage?->value === 'funnel_4',
            'is_second_lead' => (bool) $this->is_second_lead,
            'customer_locked' => (bool) $this->customer_locked,
            'second_lead_evaluated_at' => JalaliDate::toJalaliDateTime($this->second_lead_evaluated_at),
            'items' => LeadItemResource::collection($this->whenLoaded('items')),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'not_interested_reason' => $this->whenLoaded('notInterestedReason', fn () => $this->notInterestedReason ? [
                'id' => $this->notInterestedReason->id,
                'title' => $this->notInterestedReason->title,
            ] : null),
            'not_interested_reason_title' => $this->not_interested_reason_title,
            'not_interested_notes' => $this->not_interested_notes,
            'information_discrepancy' => (bool) $this->information_discrepancy,
            'information_discrepancy_notes' => $this->information_discrepancy_notes,
            // sady: گیت اولیه Funnel 3 فقط یک بار نمایش داده می‌شود
            'information_gate_completed' => $this->information_gate_completed_at !== null,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }

    protected function actor(Request $request): ?Admin
    {
        $user = $request->user();

        return $user instanceof Admin ? $user : null;
    }

    protected function canTake(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && LeadAccess::canTake($actor, $this->resource);
    }

    protected function canAssign(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && LeadAccess::canAssign($actor, $this->resource);
    }

    protected function canManage(Request $request): bool
    {
        $actor = $this->actor($request);

        return $actor !== null && LeadAccess::canManageLead($actor, $this->resource);
    }

    /**
     * @return array{key: string, label: string, can_act: bool}
     */
    protected function nextAction(): array
    {
        $key = match ($this->stage?->value) {
            'lead' => 'evaluate',
            'funnel_1_1', 'funnel_2_1', 'funnel_2_2', 'funnel_3' => 'complete_data',
            'funnel_4' => $this->shopDataComplete() ? 'copy_lead_code' : 'complete_shop_data',
            'funnel_5' => 'create_pre_invoice',
            default => 'view',
        };

        $labels = [
            'evaluate' => 'ارزیابی',
            'complete_data' => 'تکمیل اطلاعات',
            'copy_lead_code' => 'کپی کد',
            'complete_shop_data' => 'تکمیل اطلاعات فروشگاه',
            'create_pre_invoice' => 'ایجاد پیش‌فاکتور',
            'view' => 'مشاهده',
        ];

        return ['key' => $key, 'label' => $labels[$key] ?? 'مشاهده', 'can_act' => true];
    }

    protected function shopDataComplete(): bool
    {
        $customer = $this->customer;

        return $customer !== null
            && $customer->legal_name !== null
            && $customer->national_id !== null
            && $customer->economic_code !== null;
    }
}
