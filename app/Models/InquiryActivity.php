<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\InquiryActivityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inquiry_id',
    'type',
    'supplier_id',
    'actor_id',
    'metadata',
])]
class InquiryActivity extends Model
{
    public const UPDATED_AT = null;

    protected $casts = [
        'type' => InquiryActivityType::class,
        'metadata' => 'array',
        'created_at' => JalaliDateTime::class,
    ];

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'actor_id');
    }
}
