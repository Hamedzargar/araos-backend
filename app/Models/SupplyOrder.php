<?php

namespace App\Models;

use App\Casts\JalaliDate;
use App\Casts\JalaliDateTime;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'supplier_id',
    'warehouse_id',
    'invoice_id',
    'status',
    'ordered_at',
    'delivered_at',
    'created_by',
    'settlement_method',
    'invoice_type',
    'net_total',
    'tax_amount',
    'final_amount',
    'requested_amount',
    'payment_execution',
    'bank_account',
    'check_beneficiary',
    'check_national_id',
    'check_due_date',
    'check_description',
    'invoice_media_id',
])]
class SupplyOrder extends Model
{
    protected $casts = [
        'status' => SupplyOrderStatus::class,
        'ordered_at' => JalaliDateTime::class,
        'delivered_at' => JalaliDateTime::class,
        'net_total' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'requested_amount' => 'decimal:2',
        'check_due_date' => JalaliDate::class,
    ];

    protected static function booted(): void
    {
        static::created(function (SupplyOrder $order) {
            $order->seedStages();
        });
    }

    /**
     * Create the 5 workflow stages (pending) for a new order.
     */
    public function seedStages(): void
    {
        foreach (SupplyOrderStageKey::cases() as $key) {
            $this->stages()->firstOrCreate(
                ['key' => $key->value],
                ['status' => SupplyOrderStageStatus::Pending->value],
            );
        }
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(InvoiceItemComponent::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(SupplyOrderStage::class)->orderBy('id');
    }

    public function invoiceMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'invoice_media_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
