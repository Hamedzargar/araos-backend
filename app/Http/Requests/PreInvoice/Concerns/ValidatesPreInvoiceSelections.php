<?php

namespace App\Http\Requests\PreInvoice\Concerns;

use App\Enums\DeliveryTiming;
use Illuminate\Validation\Rule;

/**
 * Shared validation for the cart selections attached to a pre-invoice line
 * (also used by the lead-time preview, which only needs the selections).
 */
trait ValidatesPreInvoiceSelections
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function selectionRules(): array
    {
        return [
            'items.*.selections' => ['nullable', 'array'],
            'items.*.selections.alternatives' => ['nullable', 'array'],
            'items.*.selections.alternatives.*.bundle_bom_item_id' => ['required', 'integer', 'exists:bundle_bom_items,id'],
            'items.*.selections.alternatives.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.selections.custom_design' => ['nullable', 'array'],
            'items.*.selections.custom_design.*.bundle_bom_item_id' => ['required', 'integer', 'exists:bundle_bom_items,id'],
            'items.*.selections.custom_design.*.needed' => ['required', 'boolean'],
            'items.*.selections.branding' => ['nullable', 'array'],
            'items.*.selections.branding.*.bundle_branding_id' => ['required', 'integer', 'exists:bundle_brandings,id'],
            'items.*.selections.branding.*.needed' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function cartItemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.bundle_id' => ['required', 'integer', 'exists:bundles,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:1'],
            'items.*.delivery_timing' => ['required', Rule::enum(DeliveryTiming::class)],
        ];
    }
}
