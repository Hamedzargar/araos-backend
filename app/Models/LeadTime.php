<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inquiry_id',
    'inquiry_supplier_id',
    'supplier_id',
    'days',
    'note',
    'submitted_at',
])]
class LeadTime extends Model
{
    use HasFactory;

    protected $casts = [
        'days' => 'integer',
        'submitted_at' => 'datetime',
    ];

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function inquirySupplier(): BelongsTo
    {
        return $this->belongsTo(InquirySupplier::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
