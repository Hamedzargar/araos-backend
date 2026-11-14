<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'receiver_name',
    'quantity',
    'delivered_at',
    'notes',
    'created_by',
])]
class CustomerDelivery extends Model
{
    protected $casts = [
        'quantity' => 'integer',
        'delivered_at' => JalaliDateTime::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
