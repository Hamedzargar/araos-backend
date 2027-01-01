<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
// sady: رابطه مدیا برای برگرداندن آدرس عکس آپلودشده درخواست
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'lead_id',
    'lead_item_id',
    'name',
    'photo_media_id',
    'quantity',
    'status',
    'assigned_to',
    'product_id',
    'created_by',
    'cancellation_notes',
])]
class DataEntryRequest extends Model
{
    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function leadItem(): BelongsTo
    {
        return $this->belongsTo(LeadItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    // sady: عکس آپلودشده درخواست ورود اطلاعات
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'photo_media_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
