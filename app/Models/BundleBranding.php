<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'bundle_id',
    'product_id',
    'width',
    'height',
    'mockup_media_id',
    'description',
])]
class BundleBranding extends Model
{
    use HasFactory;

    protected $casts = [
        'width' => 'decimal:4',
        'height' => 'decimal:4',
    ];

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function mockup(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'mockup_media_id');
    }
}
