<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name',
    'operation_group_id',
    'price',
    'is_active',
    'last_price_updated_at',
])]
class Operation extends Model
{
    use HasFactory;

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'last_price_updated_at' => JalaliDateTime::class,
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(OperationGroup::class, 'operation_group_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
