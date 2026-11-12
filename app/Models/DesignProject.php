<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\DesignControlStatus;
use App\Enums\DesignProjectStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

#[Fillable(['invoice_item_id', 'status', 'approved_at'])]
class DesignProject extends Model
{
    /**
     * The design checklist parts, in order. The last is design-only (no supplier
     * step); the first three are backed by component rows. The ordered BOM rows
     * are shown above the checklist (via `items[]`) and are not a checklist part.
     */
    public const PARTS = ['needs_file', 'custom_print', 'branding', 'final_brief'];

    protected $casts = [
        'status' => DesignProjectStatus::class,
        'approved_at' => JalaliDateTime::class,
    ];

    /**
     * The component rows that back a checklist part.
     *
     * @return Collection<int, InvoiceItemComponent>
     */
    public function componentsForPart(string $part): Collection
    {
        $items = $this->items;

        return match ($part) {
            'needs_file' => $items->filter(fn ($row) => $row->design_control_status === DesignControlStatus::Substituted
                || ($row->is_cloud && ! $row->is_custom_print && ! $row->is_branding)),
            'custom_print' => $items->where('is_custom_print', true),
            'branding' => $items->where('is_branding', true),
            default => collect(),
        };
    }

    public function isRowPart(string $part): bool
    {
        return in_array($part, ['needs_file', 'custom_print', 'branding'], true);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItemComponent::class, 'invoice_item_id', 'invoice_item_id');
    }

    public function finalBrief(): HasOne
    {
        return $this->hasOne(DesignFinalBrief::class);
    }
}
