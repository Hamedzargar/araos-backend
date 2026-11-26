<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderPaymentOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'supply_order_id',
    'supply_order_request_id',
    'supplier_credit_id',
    'amount',
    'due_date',
    'method',
    'receipt_media_id',
    'cheque_media_id',
    'status',
    'paid_at',
    'supplier_approved_at',
    'supplier_approved_by',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'rejected_at',
    'rejected_by',
    'payment_date',
    'reference',
    'bank_snapshot',
    'notes',
    'mismatch_type',
    'mismatch_acknowledged',
    'created_by',
])]
class SupplyOrderPaymentOrder extends Model
{
    protected $casts = [
        'amount' => 'decimal:2',
        'due_date' => JalaliDate::class,
        'status' => SupplyOrderPaymentOrderStatus::class,
        'paid_at' => JalaliDateTime::class,
        'supplier_approved_at' => JalaliDateTime::class,
        'rejected_at' => JalaliDateTime::class,
        'payment_date' => JalaliDate::class,
        'bank_snapshot' => 'array',
        'mismatch_acknowledged' => 'boolean',
    ];

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(SupplyOrderRequest::class, 'supply_order_request_id');
    }

    public function supplierCredit(): BelongsTo
    {
        return $this->belongsTo(SupplierCredit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function supplierApprover(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'supplier_approved_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }

    public function isSupplierApproved(): bool
    {
        return $this->supplier_approved_at !== null;
    }

    public function isRejected(): bool
    {
        return $this->status === SupplyOrderPaymentOrderStatus::Rejected;
    }

    public function receiptMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'receipt_media_id');
    }

    public function chequeMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cheque_media_id');
    }
}
