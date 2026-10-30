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

#[Fillable(['invoice_item_id', 'status', 'bom_approved_at', 'approved_at'])]
class DesignProject extends Model
{
    /**
     * The design checklist parts, in order. The first and last are design-only
     * (no supplier step); the middle three are backed by component rows.
     */
    public const PARTS = ['bom_review', 'mandatory', 'custom_print', 'branding', 'final_brief'];

    protected $casts = [
        'status' => DesignProjectStatus::class,
        'bom_approved_at' => JalaliDateTime::class,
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
            'mandatory' => $items->filter(fn ($row) => $row->check_mode === 'mandatory'
                || $row->is_cloud
                || $row->design_control_status === DesignControlStatus::Substituted),
            'custom_print' => $items->where('is_custom_print', true),
            'branding' => $items->where('is_branding', true),
            default => collect(),
        };
    }

    public function isRowPart(string $part): bool
    {
        return in_array($part, ['mandatory', 'custom_print', 'branding'], true);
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
