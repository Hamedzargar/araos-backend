<?php

namespace App\Http\Resources;

use App\Models\Admin;
use App\Models\SupplierQuoteHistory;
use App\Support\JalaliDate;
use App\Support\Price;
use App\Support\SupplyAccess;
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
            'request_code' => $this->request_code,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'sale_price_rial' => $this->sale_price_rial !== null ? (float) $this->sale_price_rial : null,
            'sale_price_dollar' => $this->sale_price_dollar !== null ? (float) $this->sale_price_dollar : null,
            'sale_price_set_at' => JalaliDate::toJalaliDateTime($this->sale_price_set_at),
            'need_sale_review' => (bool) $this->need_sale_review,
            'requested_by' => $this->whenLoaded('requestedBy'),
            'notes' => $this->notes,
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'cancellation_notes' => $this->cancellation_notes,
            'submitted_at' => JalaliDate::toJalaliDateTime($this->submitted_at),
            'inquiry_suppliers' => $this->whenLoaded('product', fn () => $this->derivedSuppliers()),
            'checklist' => $this->whenLoaded('product', function () {
                $checklist = $this->checklist();
                $actor = auth('admin-api')->user();

                if ($actor instanceof Admin) {
                    $checklist['steps'] = collect($checklist['steps'])
                        ->map(function (array $step) use ($actor) {
                            $step['can_act'] = SupplyAccess::canActOnInquiryStage($actor, $this->resource, $step['key']);

                            return $step;
                        })
                        ->all();
                }

                return $checklist;
            }),
            'last_activity' => $this->whenLoaded('lastActivity', fn () => $this->lastActivity ? [
                'code' => $this->lastActivity->type?->value,
                'message' => $this->lastActivity->type?->label(),
                'at' => JalaliDate::toJalaliDateTime($this->lastActivity->created_at),
            ] : null),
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

        $suppliers = $product->suppliers;
        $actor = auth('admin-api')->user();

        if ($actor instanceof Admin
            && SupplyAccess::hasAny($actor)
            && ! SupplyAccess::isSupplyManager($actor)) {
            $suppliers = $suppliers->filter(
                fn ($supplier) => $supplier->assigned_admin_id === $actor->id,
            );
        }

        $quotes = $product->latestQuotes()->keyBy('supplier_id');

        $histories = SupplierQuoteHistory::query()
            ->where('product_id', $product->getKey())
            ->whereIn('supplier_id', $suppliers->pluck('id'))
            ->whereNotNull('offered_price')
            ->orderByDesc('id')
            ->get(['id', 'supplier_id', 'offered_price'])
            ->groupBy('supplier_id');

        return $suppliers->map(function ($supplier) use ($quotes, $histories) {
            $quote = $quotes->get($supplier->id);
            $isPrimary = (bool) $supplier->pivot->is_primary;

            $pricing = $quote ? (new SupplierQuoteResource($quote))->resolve() : null;

            if ($pricing !== null) {
                $history = $histories->get($supplier->id, collect());
                $currentIsPriced = $quote->can_supply && $quote->offered_price !== null;
                $previous = $currentIsPriced ? $history->skip(1)->first() : $history->first();

                $pricing['previous_price'] = $previous ? Price::format($previous->offered_price) : null;
            }

            return [
                'id' => $supplier->id,
                'inquiry_id' => $this->id,
                'supplier_id' => $supplier->id,
                'supplier' => new SupplierResource($supplier),
                'status' => $isPrimary ? 'approved' : ($quote ? 'pricing_submitted' : 'assigned'),
                'is_primary' => $isPrimary,
                'inquiries_enabled' => (bool) $supplier->pivot->inquiries_enabled,
                'rating' => $supplier->rating(),
                'assigned_admin' => $this->assignedAdmin($supplier),
                'pricing' => $pricing,
                'rejection_reason_id' => $this->rejection_reason_id,
                'rejection_reason_title' => $this->rejection_reason_title,
                'rejection_notes' => $this->rejection_notes,
                'submitted_at' => JalaliDate::toJalaliDateTime($quote?->submitted_at),
            ];
        })->values()->all();
    }

    protected function assignedAdmin($supplier): ?array
    {
        $admin = $supplier->assignedAdmin;

        return $admin ? [
            'id' => $admin->id,
            'full_name' => $admin->first_name.' '.$admin->last_name,
        ] : null;
    }
}
