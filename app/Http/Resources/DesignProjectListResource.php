<?php

namespace App\Http\Resources;

use App\Enums\DesignProjectStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Light dashboard row for the design-projects list (no items / final brief).
 */
class DesignProjectListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_item_id' => $this->invoice_item_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'product_name' => $this->invoiceItem?->bundle?->name,
            'product_type' => $this->invoiceItem?->bundle?->bundle_type?->value,
            'customer_name' => $this->invoiceItem?->invoice?->customer?->legal_name,
            'order_quantity' => $this->invoiceItem?->quantity !== null ? (float) $this->invoiceItem->quantity : null,
            'delivery_date' => JalaliDate::toJalaliDate($this->invoiceItem?->delivery_date),
            'progress' => [
                'approved' => (int) ($this->approved_items_count ?? 0),
                'total' => (int) ($this->items_count ?? 0),
            ],
            'action' => $this->action(),
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
        ];
    }

    /**
     * The row action, derived from the project status.
     *
     * @return array{key: string, label: string}
     */
    protected function action(): array
    {
        return match ($this->status) {
            DesignProjectStatus::Pending => ['key' => 'review', 'label' => 'بررسی'],
            DesignProjectStatus::InProgress => ['key' => 'details', 'label' => 'جزییات'],
            DesignProjectStatus::Completed => ['key' => 'view', 'label' => 'مشاهده'],
            default => ['key' => 'view', 'label' => 'مشاهده'],
        };
    }
}
