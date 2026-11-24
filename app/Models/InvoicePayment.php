<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'invoice_id',
    'role',
    'method',
    'amount',
    'status',
    'source',
    'credit_id',
    'rejection_reason_id',
    'rejection_reason_title',
    'rejection_notes',
    'rejected_at',
    'rejected_by',
    'due_date',
    'paid_at',
    'payment_date',
    'check_number',
    'check_due_date',
    'bank_name',
    'bank_account_id',
    'transfer_reference',
    'receipt_media_id',
    'notes',
    'created_by',
])]
class InvoicePayment extends Model
{
    use HasAuditLog, HasFactory, SoftDeletes;

    protected $casts = [
        'role' => PaymentRole::class,
        'method' => PaymentMethod::class,
        'status' => PaymentStatus::class,
        'source' => PaymentSource::class,
        'amount' => 'decimal:2',
        'due_date' => JalaliDate::class,
        'paid_at' => JalaliDateTime::class,
        'rejected_at' => JalaliDateTime::class,
        'payment_date' => JalaliDate::class,
        'check_due_date' => JalaliDate::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'receipt_media_id');
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(Credit::class);
    }

    public function decisionDate(): ?\Carbon\Carbon
    {
        if ($this->method === PaymentMethod::Check) {
            return $this->check_due_date ?? $this->due_date;
        }

        if ($this->method === PaymentMethod::Credit) {
            return $this->due_date;
        }

        return null;
    }

    public function decisionRequired(): bool
    {
        $date = $this->decisionDate();

        if ($date === null || $date->gt(today())) {
            return false;
        }

        if ($this->method === PaymentMethod::Check) {
            return $this->status === PaymentStatus::Pending;
        }

        if ($this->method === PaymentMethod::Credit) {
            return $this->status === PaymentStatus::Paid;
        }

        return false;
    }

    public function decisionType(): ?string
    {
        if ($this->method === PaymentMethod::Check) {
            return match ($this->status) {
                PaymentStatus::Pending => 'check_due',
                PaymentStatus::Bounced => 'bounced_check',
                default => null,
            };
        }

        if ($this->method === PaymentMethod::Credit) {
            return match ($this->status) {
                PaymentStatus::Paid => 'credit_due',
                PaymentStatus::Overdue => 'credit_overdue',
                default => null,
            };
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    public function allowedDecisionActions(): array
    {
        if ($this->method === PaymentMethod::Check) {
            if ($this->status === PaymentStatus::Pending && $this->decisionRequired()) {
                return ['mark_paid', 'mark_bounced'];
            }

            if ($this->status === PaymentStatus::Bounced) {
                return ['mark_paid'];
            }

            return [];
        }

        if ($this->method === PaymentMethod::Credit && $this->decisionRequired()) {
            return ['extend', 'mark_overdue'];
        }

        return [];
    }
}
