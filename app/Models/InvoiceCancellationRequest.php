<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\InvoiceCancellationRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'status',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'cancellation_notes',
    'cancellation_penalty',
    'requested_by',
    'decided_by',
    'decided_at',
])]
class InvoiceCancellationRequest extends Model
{
    protected $casts = [
        'status' => InvoiceCancellationRequestStatus::class,
        'cancellation_penalty' => 'decimal:2',
        'decided_at' => JalaliDateTime::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'decided_by');
    }
}
