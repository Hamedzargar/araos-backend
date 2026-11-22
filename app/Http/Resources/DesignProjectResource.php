<?php

namespace App\Http\Resources;

use App\Enums\DesignPartStatus;
use App\Models\InvoiceItemComponent;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class DesignProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $total = $this->items->count();
        $approved = $this->items->whereNotNull('approved_at')->count();

        return [
            'id' => $this->id,
            'invoice_item_id' => $this->invoice_item_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'product_name' => $this->invoiceItem?->bundle?->name,
            'product_type' => $this->invoiceItem?->bundle?->bundle_type?->value,
            'description' => $this->invoiceItem?->bundle?->sale_description ?? $this->invoiceItem?->bundle?->short_description,
            'image' => $this->invoiceItem?->bundle?->getFirstMediaUrl('featured_image') ?: null,
            'customer_name' => $this->invoiceItem?->invoice?->customer?->legal_name,
            'order_quantity' => $this->invoiceItem?->quantity !== null ? (float) $this->invoiceItem->quantity : null,
            'bom_item_count' => $this->invoiceItem?->bundle?->bomItems()->count(),
            'delivery_date' => JalaliDate::toJalaliDate($this->invoiceItem?->delivery_date),
            'progress' => ['approved' => $approved, 'total' => $total],
            'parts' => $this->parts(),
            'items' => InvoiceItemComponentResource::collection($this->whenLoaded('items')),
            'final_brief' => new DesignFinalBriefResource($this->whenLoaded('finalBrief')),
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
        ];
    }

    /**
     * The 4 design parts with progress + status + action (checklist rows). The
     * ordered BOM rows are returned separately in `items[]` and shown above the
     * checklist; design does not approve the overall BOM.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parts(): array
    {
        $project = $this->resource;

        return [
            $this->rowPart('needs_file', 'اقلام نیازمند فایل', 'به‌روزرسانی اسنپ‌شات فایل اقلام', $project->componentsForPart('needs_file')),
            $this->rowPart('custom_print', 'دیزاین اختصاصی', 'بررسی دیزاین اختصاصی و ابعاد جعبه', $project->componentsForPart('custom_print')),
            $this->rowPart('branding', 'برندینگ', 'بررسی برندینگ و ماکاپ', $project->componentsForPart('branding')),
            $this->designOnlyPart('final_brief', 'بریف اجرایی', 'بررسی و تغییر بریف اجرایی', $this->finalBrief?->approved_at !== null),
        ];
    }

    /**
     * A part backed by component rows.
     *
     * @param  Collection<int, InvoiceItemComponent>  $rows
     * @return array<string, mixed>
     */
    protected function rowPart(string $key, string $label, string $description, Collection $rows): array
    {
        $status = $this->partStatus($rows);

        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'applicable' => $status !== DesignPartStatus::NotApplicable,
            'first_touch' => $rows->contains(fn ($row) => $row->firstTouch() === 'design') ? 'design' : 'supply',
            'progress' => [
                'approved' => $rows->whereNotNull('approved_at')->count(),
                'total' => $rows->count(),
            ],
            'status' => $status->value,
            'status_label' => $status->label(),
            'action' => $this->partAction($status),
            'done' => in_array($status, [DesignPartStatus::SupplierApproved, DesignPartStatus::NotApplicable], true),
        ];
    }

    /**
     * A design-only part (no supplier step): the final brief.
     *
     * @return array<string, mixed>
     */
    protected function designOnlyPart(string $key, string $label, string $description, bool $approved): array
    {
        $status = $approved ? DesignPartStatus::DesignApproved : DesignPartStatus::NotStarted;

        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'applicable' => true,
            'first_touch' => 'design',
            'progress' => ['approved' => $approved ? 1 : 0, 'total' => 1],
            'status' => $status->value,
            'status_label' => $status->label(),
            'action' => $this->partAction($status),
            'done' => $approved,
        ];
    }

    /**
     * Derive a part's status from its component rows.
     *
     * Precedence: supplier rejection > all supplier-approved > all design-approved
     * (awaiting supplier) > some design-approved > not started.
     *
     * @param  Collection<int, InvoiceItemComponent>  $rows
     */
    protected function partStatus(Collection $rows): DesignPartStatus
    {
        if ($rows->isEmpty()) {
            return DesignPartStatus::NotApplicable;
        }

        $rejected = $rows->contains(fn ($row) => $row->supplier_design_approved === false
            || $row->rejection_context === 'supply_order');

        if ($rejected) {
            return DesignPartStatus::SupplierRejected;
        }

        $total = $rows->count();

        if ($rows->where('supplier_approved', true)->count() === $total) {
            return DesignPartStatus::SupplierApproved;
        }

        $approved = $rows->whereNotNull('approved_at')->count();

        if ($approved === $total) {
            return DesignPartStatus::AwaitingSupplier;
        }

        if ($approved > 0) {
            return DesignPartStatus::DesignApproved;
        }

        return DesignPartStatus::NotStarted;
    }

    /**
     * @return array{key: string, label: string}
     */
    protected function partAction(DesignPartStatus $status): array
    {
        return match ($status) {
            DesignPartStatus::NotApplicable => ['key' => 'none', 'label' => '—'],
            DesignPartStatus::NotStarted => ['key' => 'review', 'label' => 'بررسی'],
            DesignPartStatus::DesignApproved, DesignPartStatus::AwaitingSupplier => ['key' => 'details', 'label' => 'جزئیات'],
            DesignPartStatus::SupplierApproved, DesignPartStatus::SupplierRejected => ['key' => 'view', 'label' => 'مشاهده'],
        };
    }
}
