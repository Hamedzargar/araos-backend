<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\CreditStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'invoice_id',
    'requested_amount',
    'approved_amount',
    'due_date',
    'sale_note',
    'customer_name',
    'customer_phone',
    'signed_media_id',
    'status',
    'credit_code',
    'requested_by',
    'customer_confirmed_at',
    'document_uploaded_at',
    'approved_by',
    'approved_at',
    'rejected_by',
    'rejected_at',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'consumed_at',
    'paid_at',
    'cancelled_at',
])]
class Credit extends Model
{
    protected $casts = [
        'status' => CreditStatus::class,
        'requested_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'due_date' => JalaliDate::class,
        'customer_confirmed_at' => JalaliDateTime::class,
        'document_uploaded_at' => JalaliDateTime::class,
        'approved_at' => JalaliDateTime::class,
        'rejected_at' => JalaliDateTime::class,
        'consumed_at' => JalaliDateTime::class,
        'paid_at' => JalaliDateTime::class,
        'cancelled_at' => JalaliDateTime::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function signedMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'signed_media_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }

    public function rejectionReason(): BelongsTo
    {
        return $this->belongsTo(RejectionReason::class, 'rejection_reason_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(InvoicePayment::class);
    }
}
