<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bundle_id', 'price', 'currency', 'snapshot', 'reason'])]
class BundlePriceHistory extends Model
{
    use HasFactory;

    protected $table = 'bundle_price_history';

    protected $casts = [
        'price' => 'decimal:2',
        'snapshot' => 'array',
    ];

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }
}
