<?php

namespace App\Http\Resources;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Support\JalaliDate;
use App\Support\SupplyOrderStageState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        [$overallStatus, $overallStatusLabel] = $this->overallStatus();

        return [
            'id' => $this->id,
            'parent_supply_order_id' => $this->parent_supply_order_id,
            'parent_supply_order' => $this->whenLoaded('parent', fn () => $this->parent ? [
                'id' => $this->parent->id,
                'status' => $this->parent->status?->value,
                'status_label' => $this->parent->status?->label(),
            ] : null),
            'is_delayed' => (bool) $this->is_delayed,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'legal_name' => $this->supplier->legal_name,
                'national_id' => $this->supplier->national_id,
                'account_holder' => $this->supplier->account_holder,
                'account_number' => $this->supplier->account_number,
                'card_number' => $this->supplier->card_number,
                'sheba_number' => $this->supplier->sheba_number,
            ] : null),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
            ] : null),
            'invoice_id' => $this->invoice_id,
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
            'paid_order_amount' => $this->whenLoaded('paymentOrders', fn () => (float) $this->paymentOrders
                ->filter(fn ($order) => $order->status === SupplyOrderPaymentOrderStatus::Paid)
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
     * Human-readable workflow status derived from the stages + finance/warehouse
     * sub-states. `status` alone is only the order lifecycle (ordered/delivered).
     *
     * @return array{0: string, 1: string}
     */
    protected function overallStatus(): array
    {
        if ($this->status === SupplyOrderStatus::Cancelled) {
            return ['cancelled', 'لغو شده'];
        }

        if (! $this->relationLoaded('stages')) {
            return [$this->status?->value ?? 'unknown', $this->status?->label() ?? 'نامشخص'];
        }

        $stages = $this->stages->keyBy(fn ($stage) => $stage->key?->value);
        $isDone = fn (string $key) => ($key === 'invoice_upload' && $this->settlement_method === 'cash')
            || $stages->get($key)?->status === SupplyOrderStageStatus::Done;
        $isRejected = fn (string $key) => $stages->get($key)?->status === SupplyOrderStageStatus::Rejected;

        if (! $isDone('buying')) {
            if ($isRejected('buying')) {
                return ['buying_rejected', 'رد شده در خرید'];
            }

            $state = SupplyOrderStageState::for($this->resource, SupplyOrderStageKey::Buying);

            return match ($state['state']) {
                'awaiting_design' => ['awaiting_design', 'در انتظار تایید طراحی'],
                'awaiting_supplier_design' => ['awaiting_supplier_design', 'در انتظار تایید طراحی توسط تامین‌کننده'],
                'awaiting_feasibility' => ['awaiting_feasibility', 'در انتظار تایید امکان‌سنجی'],
                'awaiting_payment_request' => ['awaiting_finance', 'در انتظار تایید مالی'],
                'awaiting_finance_approval' => ['awaiting_finance', 'در انتظار تایید مالی'],
                'awaiting_payment' => ['awaiting_payment', 'در انتظار پرداخت'],
                'awaiting_supplier_approval' => ['awaiting_supplier_payment_approval', 'در انتظار تایید پرداخت توسط تامین‌کننده'],
                default => ['buying', 'در حال خرید'],
            };
        }

        if (! $isDone('warehouse_delivery')) {
            if ($isRejected('warehouse_delivery')) {
                return ['delivery_rejected', 'رد شده در تحویل'];
            }

            return $this->promised_delivery_date === null
                ? ['awaiting_delivery_date', 'در انتظار اعلام تاریخ تحویل']
                : ['awaiting_warehouse_delivery', 'در انتظار تحویل به انبار'];
        }

        if (! $isDone('warehouse_approval')) {
            if ($this->warehouse_status === SupplyOrderWarehouseStatus::Rejected) {
                return ['warehouse_rejected', 'رد شده در انبار'];
            }

            if ($this->warehouse_status === SupplyOrderWarehouseStatus::AcceptedWithIssues) {
                return ['warehouse_decision', 'نیاز به تصمیم انبار'];
            }

            return ['awaiting_warehouse_approval', 'در انتظار تایید انبار'];
        }

        if (! $isDone('invoice_upload')) {
            if ($this->settlement_method === 'credit' && $this->supplier_invoice_approved_at === null) {
                return ['awaiting_supplier_invoice_approval', 'در انتظار تایید فاکتور توسط تامین‌کننده'];
            }

            return ['awaiting_invoice_upload', 'در انتظار بارگذاری فاکتور'];
        }

        $finalState = SupplyOrderStageState::for($this->resource, SupplyOrderStageKey::FinalSettlement);

        if ($finalState['state'] === 'rejected') {
            return ['final_settlement_rejected', 'رد شده در تسویه نهایی'];
        }

        if ($finalState['state'] !== 'done') {
            return ['awaiting_final_settlement', 'در انتظار تسویه نهایی'];
        }

        return ['completed', 'تکمیل شده'];
    }
}
