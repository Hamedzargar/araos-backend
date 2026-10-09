<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product' => new ProductResource($this->whenLoaded('product')),
            'is_manual' => $this->is_manual,
            'request_code' => $this->request_code,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'sale_price_toman' => $this->sale_price_toman !== null ? (float) $this->sale_price_toman : null,
            'sale_price_dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
            'sale_price_set_at' => JalaliDate::toJalaliDateTime($this->sale_price_set_at),
            'need_sale_review' => (bool) $this->need_sale_review,
            'requested_by' => $this->whenLoaded('requestedBy'),
            'notes' => $this->notes,
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'submitted_at' => JalaliDate::toJalaliDateTime($this->submitted_at),
            'inquiry_suppliers' => $this->whenLoaded('product', fn () => $this->derivedSuppliers()),
            'checklist' => $this->whenLoaded('product', fn () => $this->checklist()),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    /**
     * Suppliers are attached to the variation (product_supplier); their quotes
     * live in supplier_quotes. This projects both into the legacy
     * `inquiry_suppliers` shape so the frontend keeps working.
     */
    protected function derivedSuppliers(): array
    {
        $product = $this->product;

        if (! $product) {
            return [];
        }

        $quotes = $product->latestQuotes()->keyBy('supplier_id');

        return $product->suppliers->map(function ($supplier) use ($quotes) {
            $quote = $quotes->get($supplier->id);
            $isPrimary = (bool) $supplier->pivot->is_primary;

            return [
                'id' => $supplier->id,
                'inquiry_id' => $this->id,
                'supplier_id' => $supplier->id,
                'supplier' => new SupplierResource($supplier),
                'status' => $isPrimary ? 'approved' : ($quote ? 'pricing_submitted' : 'assigned'),
                'is_primary' => $isPrimary,
                'inquiries_enabled' => (bool) $supplier->pivot->inquiries_enabled,
                'rating' => $supplier->rating(),
                'specialist' => $this->specialist($supplier),
                'pricing' => $quote ? (new SupplierQuoteResource($quote))->resolve() : null,
                'rejection_reason_id' => $this->rejection_reason_id,
                'rejection_reason_title' => $this->rejection_reason_title,
                'rejection_notes' => $this->rejection_notes,
                'submitted_at' => JalaliDate::toJalaliDateTime($quote?->submitted_at),
            ];
        })->values()->all();
    }

    protected function specialist($supplier): ?array
    {
        $marketer = $supplier->marketer;

        return $marketer ? [
            'id' => $marketer->id,
            'full_name' => $marketer->first_name.' '.$marketer->last_name,
        ] : null;
    }
}
