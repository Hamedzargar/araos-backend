<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'price_inquiry_request_id',
    'supplier_id',
    'price',
    'lead_time_days',
    'description',
    'expires_at',
    'created_by',
])]
class PriceInquiryQuote extends Model
{
    protected $casts = [
        'price' => 'decimal:2',
        'lead_time_days' => 'integer',
        'expires_at' => JalaliDateTime::class,
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PriceInquiryRequest::class, 'price_inquiry_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
