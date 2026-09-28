<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'bundle_id',
    'product_id',
    'parent_id',
    'quantity',
    'check_mode',
    'is_changeable',
    'change_type',
    'alternatives',
])]
class BundleBomItem extends Model
{
    use HasFactory;

    protected $casts = [
        'quantity' => 'decimal:4',
        'is_changeable' => 'boolean',
        'alternatives' => 'array',
    ];

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
