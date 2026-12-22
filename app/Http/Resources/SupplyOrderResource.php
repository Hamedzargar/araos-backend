<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Support\JalaliDate;
use App\Support\SupplyOrderStageState;
use App\Support\SupplyOrderWorkflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $currentStage = $this->currentStage();
        $currentState = $currentStage !== null
            ? SupplyOrderStageState::for($this->resource, $currentStage)
            : null;
        [$overallStatus, $overallStatusLabel] = $this->overallStatus($currentStage, $currentState);

        $requestedTotal = $this->relationLoaded('requests')
            ? (float) $this->requests
                ->reject(fn ($request) => $request->status === SupplyOrderRequestStatus::Rejected)
                ->sum(fn ($request) => (float) ($request->requested_amount ?? $request->document_amount ?? $request->system_amount ?? 0))
            : null;

        $paidOrderTotal = $this->relationLoaded('paymentOrders')
            ? (float) $this->paymentOrders
                ->filter(fn ($order) => $order->status === SupplyOrderPaymentOrderStatus::Paid)
                ->sum('amount')
            : null;

        return [
            'id' => $this->id,
            'parent_supply_order_id' => $this->parent_supply_order_id,
            'parent_supply_order' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'status' => $this->parent->status?->value,
                'status_label' => $this->parent->status?->label(),
            ] : null),
            'is_delayed' => (bool) $this->is_delayed,
            'can_be_cancelled' => (bool) $this->can_be_cancelled,
            'cancellation_requested_at' => JalaliDate::toJalaliDateTime($this->cancellation_requested_at),
            'is_free' => $this->isFree(),
            'label' => $this->label(),
            'label_label' => $this->labelLabel(),
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'legal_name' => $this->supplier->legal_name,
                'national_id' => $this->supplier->national_id,
                'is_profile_completed' => (bool) $this->supplier->is_profile_completed,
                'account_holder' => $this->supplier->defaultBankAccount()?->account_holder,
                'account_number' => $this->supplier->defaultBankAccount()?->account_number,
                'card_number' => $this->supplier->defaultBankAccount()?->card_number,
                'sheba_number' => $this->supplier->defaultBankAccount()?->sheba_number,
            ] : null),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
            ] : null),
            'invoice_id' => $this->invoice_id,
            'invoice_frozen' => $this->whenLoaded('invoice', fn () => $this->invoice
                ? ($this->invoice->status === InvoiceStatus::Cancelled || $this->invoice->hasPendingCancellationRequest())
                : false),
            'cancellation_pending' => $this->whenLoaded('invoice', fn () => $this->invoice
                ? $this->invoice->hasPendingCancellationRequest()
                : false),
            'design_snapshot_id' => $this->design_snapshot_id,
            'design_snapshot' => $this->whenLoaded('designSnapshot', fn () => $this->designSnapshot ? [
                'id' => $this->designSnapshot->id,
                'version' => $this->designSnapshot->version,
                'status' => $this->designSnapshot->status,
                'parts' => $this->designSnapshot->parts->map(fn ($part) => [
                    'id' => $part->id,
                    'part' => $part->part,
                    'component_id' => $part->component_id,
                    'files' => $part->files ?? [],
                    'description' => $part->description,
                    'approved_at' => JalaliDate::toJalaliDateTime($part->approved_at),
                    'supplier_approved_at' => JalaliDate::toJalaliDateTime($part->supplier_approved_at),
                    'supplier_rejected_at' => JalaliDate::toJalaliDateTime($part->supplier_rejected_at),
                ])->values(),
            ] : null),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'overall_status' => $overallStatus,
            'overall_status_label' => $overallStatusLabel,
            'current_stage' => $currentStage?->value,
            'current_stage_label' => $currentStage?->label(),
            'current_stage_state' => $currentState['state'] ?? null,
            'current_stage_state_label' => $currentState['state_label'] ?? null,
            'current_stage_badge' => $currentState['badge'] ?? null,
            'ordered_at' => JalaliDate::toJalaliDateTime($this->ordered_at),
            'delivered_at' => JalaliDate::toJalaliDateTime($this->delivered_at),
            'supplier_accepted_at' => JalaliDate::toJalaliDateTime($this->supplier_accepted_at),
            'expected_date' => JalaliDate::toJalaliDate($this->expected_date),
            'promised_delivery_date' => JalaliDate::toJalaliDate($this->promised_delivery_date),
            'deliverer_name' => $this->deliverer_name,
            'delivery_description' => $this->delivery_description,
            'description' => $this->delivery_description,
            'is_overdue' => (bool) $this->is_overdue,
            'warehouse_status' => $this->warehouse_status?->value,
            'warehouse_status_label' => $this->warehouse_status?->label(),
            'has_discrepancy' => in_array($this->warehouse_status, [
                SupplyOrderWarehouseStatus::AcceptedWithIssues,
                SupplyOrderWarehouseStatus::Rejected,
            ], true),
            'requires_finance_approval' => $this->requires_finance_approval,
            'finance_status' => $this->finance_status?->value,
            'finance_status_label' => $this->finance_status?->label(),
            'finance_requirement_set_at' => JalaliDate::toJalaliDateTime($this->finance_requirement_set_at),
            'finance_approved_at' => JalaliDate::toJalaliDateTime($this->finance_approved_at),
            'accepted_quantity' => (int) $this->accepted_quantity,
            'missing_quantity' => (int) $this->missing_quantity,
            'damaged_quantity' => (int) $this->damaged_quantity,
            'warehouse_approved_at' => JalaliDate::toJalaliDateTime($this->warehouse_approved_at),
            'decide_after' => JalaliDate::toJalaliDateTime($this->decide_after),

            // Workflow stages (checklist)
            'stages' => $this->whenLoaded('stages', fn () => $this->stages->map(function ($stage) {
                $state = SupplyOrderStageState::for($this->resource, $stage->key);

                return [
                    'key' => $stage->key?->value,
                    'label' => $stage->key?->label(),
                    'status' => $stage->status?->value,
                    'status_label' => $stage->status?->label(),
                    'stage_status_label' => $state['state_label'],
                    'state' => $state['state'],
                    'state_label' => $state['state_label'],
                    'next_action' => $state['next_action'],
                    'next_action_label' => $state['next_action_label'],
                    'can_act' => $state['can_act'],
                    'blocked_reason' => $state['blocked_reason'],
                    'badge' => $state['badge'],
                    'started_at' => JalaliDate::toJalaliDateTime($stage->started_at),
                    'completed_at' => JalaliDate::toJalaliDateTime($stage->completed_at),
                    'rejected_at' => JalaliDate::toJalaliDateTime($stage->rejected_at),
                    'notes' => $stage->notes,
                ];
            })),
            'stages_progress' => $this->whenLoaded('stages', fn () => [
                'done' => $this->stages->where('status', SupplyOrderStageStatus::Done)->count(),
                'total' => $this->stages->count(),
            ]),

            // The single product this order is for
            'component' => $this->whenLoaded('component', fn () => $this->component
                ? new InvoiceItemComponentResource($this->component)
                : null),
            'products' => $this->whenLoaded('component', fn () => $this->component?->product
                ? [$this->component->product->displayName()]
                : []),
            'total_quantity' => $this->whenLoaded('component', fn () => (int) ($this->component?->ordered_quantity ?? 0)),

            // Amounts
            'system_amount' => $this->systemAmount(),
            'document_amount' => $this->documentAmount(),
            'requested_amount' => $this->requestedAmount(),
            'paid_amount' => $this->paidAmount(),

            // Supplier request + finance
            'request' => $this->whenLoaded('latestRequest', fn () => $this->latestRequest
                ? new SupplyOrderRequestResource($this->latestRequest)
                : null),
            'requests' => SupplyOrderRequestResource::collection($this->whenLoaded('requests')),
            'payments' => SupplyOrderPaymentResource::collection($this->whenLoaded('payments')),
            'payment_orders' => SupplyOrderPaymentOrderResource::collection($this->whenLoaded('paymentOrders')),
            'paid_order_amount' => $paidOrderTotal,
            'total_payable_amount' => $requestedTotal !== null && $paidOrderTotal !== null
                ? max(0, $requestedTotal - $paidOrderTotal)
                : null,
            'unpaid_amount' => $this->whenLoaded('paymentOrders', fn () => (float) $this->paymentOrders
                ->filter(fn ($order) => $order->status === SupplyOrderPaymentOrderStatus::Pending)
                ->sum('amount')),
            'rejections' => SupplyOrderRejectionResource::collection($this->whenLoaded('rejections')),
            'delays' => SupplyOrderDelayResource::collection($this->whenLoaded('delays')),
            'scraps' => ScrapResource::collection($this->whenLoaded('scraps')),

            // Settlement & credit (تسویه و اعتبار)
            'settlement_method' => $this->settlement_method,
            'invoice_type' => $this->invoice_type,
            'net_total' => $this->net_total !== null ? (float) $this->net_total : null,
            'tax_amount' => $this->tax_amount !== null ? (float) $this->tax_amount : null,
            'final_amount' => $this->final_amount !== null ? (float) $this->final_amount : null,
            'payment_execution' => $this->payment_execution,
            'bank_account' => $this->bank_account,
            'check_beneficiary' => $this->check_beneficiary,
            'check_national_id' => $this->check_national_id,
            'check_due_date' => JalaliDate::toJalaliDate($this->check_due_date),
            'check_description' => $this->check_description,
            'invoice_media' => $this->whenLoaded('invoiceMedia', fn () => $this->invoiceMedia ? [
                'id' => $this->invoiceMedia->getKey(),
                'url' => $this->invoiceMedia->getUrl(),
                'file_name' => $this->invoiceMedia->file_name,
            ] : null),

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    /**
     * The first stage that is not done. The list and the detail use the same
     * source so `overall_status` always matches the current stage's `state`.
     */
    protected function currentStage(): ?SupplyOrderStageKey
    {
        if (! $this->relationLoaded('stages')) {
            return null;
        }

        $workflow = new SupplyOrderWorkflow;

        foreach (SupplyOrderWorkflow::ORDER as $key) {
            if (! $workflow->isDone($this->resource, $key)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Human-readable workflow status. This is the current stage's derived state,
     * not a separate mapping, so the list badge and the detail stage row cannot
     * drift. `current_stage` / `current_stage_label` provide the stage context.
     *
     * @param  array{state: string, state_label: string, next_action: string|null, next_action_label: string|null, can_act: bool, blocked_reason: string|null, badge: string|null}|null  $currentState
     * @return array{0: string, 1: string}
     */
    protected function overallStatus(?SupplyOrderStageKey $currentStage, ?array $currentState): array
    {
        if ($this->status === SupplyOrderStatus::Cancelled) {
            return ['cancelled', 'لغو شده'];
        }

        if (! $this->relationLoaded('stages')) {
            return [$this->status?->value ?? 'unknown', $this->status?->label() ?? 'نامشخص'];
        }

        if ($currentStage === null || $currentState === null) {
            return ['completed', 'تکمیل شده'];
        }

        return [$currentState['state'], $currentState['state_label']];
    }
}
