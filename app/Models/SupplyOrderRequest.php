<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A supplier's request on a supply order: the uploaded purchase invoice + the
 * amount the supplier asks for (submitted in one action). Finance approves or
 * rejects it.
 */
#[Fillable([
    'supply_order_id',
    'invoice_media_id',
    'document_amount',
    'requested_amount',
    'system_amount',
    'mismatch_type',
    'approval_mode',
    'status',
    'bank_snapshot',
    'approved_by',
    'approved_at',
    'created_by',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'notes',
])]
class SupplyOrderRequest extends Model
{
    protected $casts = [
        'document_amount' => 'decimal:2',
        'requested_amount' => 'decimal:2',
        'system_amount' => 'decimal:2',
        'status' => SupplyOrderRequestStatus::class,
        'bank_snapshot' => 'array',
        'approved_at' => JalaliDateTime::class,
    ];

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function invoiceMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'invoice_media_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(SupplyOrderPaymentOrder::class);
    }
}
