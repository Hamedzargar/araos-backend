<?php

namespace App\Http\Resources;

use App\Enums\ProductType;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Unified line resource for an invoice item component. Used by the supply order
 * (delivery) and the design workspace (BOM / branding / custom print / cloud).
 */
class InvoiceItemComponentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_item_id' => $this->invoice_item_id,
            'supply_order_id' => $this->supply_order_id,
            'product_id' => $this->product_id,
            'product' => $this->whenLoaded('product', fn () => $this->product ? [
                'id' => $this->product->id,
                'name' => $this->product->displayName(),
                'sku' => $this->product->sku,
                'category' => $this->product->resolvedCategory()
                    ? new CategoryResource($this->product->resolvedCategory())
                    : null,
                'category_path' => $this->product->categoryPath(),
                'image' => $this->product->resolvedFeaturedImageUrl(),
            ] : null),
            // The original BOM product (before any alternative/substitution).
            'bom_product' => $this->whenLoaded('bomItem', fn () => $this->bomItem?->product ? [
                'id' => $this->bomItem->product->id,
                'name' => $this->bomItem->product->displayName(),
            ] : null),
            'unit_of_measure' => $this->whenLoaded('product', fn () => new UnitOfMeasureResource($this->product->unitOfMeasure)),
            'check_mode' => $this->check_mode,
            'quantity' => (float) $this->quantity,
            'ordered_quantity' => (int) $this->ordered_quantity,
            'delivered_quantity' => (int) $this->delivered_quantity,

            // Specs grid (supply order)
            'net_need' => (float) $this->quantity,
            'claimed_price' => $this->claimedPrice(),
            'lead_time_normal' => $this->leadTimes()['normal'],
            'lead_time_vip' => $this->leadTimes()['vip'],
            'delivery_date' => $this->whenLoaded('invoiceItem', fn () => JalaliDate::toJalaliDate($this->invoiceItem?->delivery_date)),
            'customer_payment_status' => $this->whenLoaded('invoiceItem', fn () => $this->invoiceItem?->invoice?->customer_approved ? 'approved' : 'pending'),

            // Roles
            'is_bom' => $this->is_bom,
            'is_branding' => $this->is_branding,
            'is_custom_print' => $this->is_custom_print,
            'is_cloud' => $this->is_cloud,
            'kinds' => $this->kinds(),

            // Design flags
            'design_sync_needed' => $this->requiresDesignSync(),
            'design_review_needed' => $this->designReviewNeeded(),
            'first_touch' => $this->firstTouch(),
            'supplier_design_approved' => $this->supplier_design_approved,
            'supplier_approved' => $this->supplier_approved,

            // Design detail
            'design_control_status' => $this->design_control_status?->value,
            'design_control_status_label' => $this->design_control_status?->label(),
            'substituted_product_id' => $this->substituted_product_id,
            'substituted_product' => $this->whenLoaded('substitutedProduct', fn () => $this->substitutedProduct ? [
                'id' => $this->substitutedProduct->id,
                'name' => $this->substitutedProduct->displayName(),
            ] : null),
            'width' => $this->width !== null ? (float) $this->width : null,
            'height' => $this->height !== null ? (float) $this->height : null,
            'box_dimensions' => $this->box_dimensions,
            'box_material' => $this->box_material,
            'item_type' => $this->item_type,
            'item_type_label' => $this->item_type ? ProductType::tryFrom($this->item_type)?->label() : null,
            'has_substituted_goods' => $this->has_substituted_goods,
            'substitution_reason' => $this->substitution_reason,
            'snapshots' => $this->snapshots,

            'notes' => $this->notes,
            'approved' => $this->approved_at !== null,
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),

            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rejection_context' => $this->rejection_context,

            'files' => $this->getMedia('design')->map(fn ($media) => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
                'file_name' => $media->file_name,
            ]),
        ];
    }
}
