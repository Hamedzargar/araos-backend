<?php

namespace App\Models;

use App\Enums\InquirySupplierStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'inquiry_id',
    'supplier_id',
    'status',
    'price',
    'currency',
    'lead_time_days',
    'submitted_at',
    'notes',
])]
class InquirySupplier extends Model
{
    use HasFactory;

    protected $casts = [
        'status' => InquirySupplierStatus::class,
        'price' => 'decimal:2',
        'lead_time_days' => 'integer',
        'submitted_at' => 'datetime',
    ];

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function leadTimes(): HasMany
    {
        return $this->hasMany(LeadTime::class, 'inquiry_supplier_id');
    }

    public function scopeSubmitted($query)
    {
        return $query->where('status', InquirySupplierStatus::Submitted->value);
    }
}
