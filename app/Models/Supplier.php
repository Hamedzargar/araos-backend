<?php

namespace App\Models;

use App\Contracts\Approvable;
use App\Enums\SupplierStatus;
use App\Traits\HasApproval;
use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable([
    'name',
    'legal_name',
    'supplier_name',
    'email',
    'is_active',
    'status',
    'nature',
    'contact_name',
    'head_office_address',
    'registration_number',
    'national_id',
    'national_code',
    'economic_code',
    'warehouse_address',
    'landline',
    'financial_manager_name',
    'financial_manager_mobile',
    'is_profile_completed',
    'is_printed_only',
    'assigned_admin_id',
    'created_by',
    'rating',
])]
class Supplier extends Model implements Approvable, HasMedia
{
    use HasApproval, HasAuditLog, HasFactory, InteractsWithMedia;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_profile_completed' => 'boolean',
            'is_printed_only' => 'boolean',
            'status' => SupplierStatus::class,
            'rating' => 'decimal:1',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('supplier-documents');
    }

    public function approvalContext(): string
    {
        return 'supplier';
    }

    public function onApproved(): void
    {
        $this->update(['status' => SupplierStatus::Approved->value]);
    }

    public function onRejected(string $reason): void
    {
        $this->update(['status' => SupplierStatus::Rejected->value]);
    }

    public function workAreas(): BelongsToMany
    {
        return $this->belongsToMany(SupplierWorkArea::class, 'supplier_work_area', 'supplier_id', 'work_area_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(SupplierCategory::class, 'supplier_supplier_category', 'supplier_id', 'supplier_category_id');
    }

    public function phones(): HasMany
    {
        return $this->hasMany(SupplierPhone::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(SupplierBankAccount::class);
    }

    public function defaultPhone(): ?SupplierPhone
    {
        return $this->phones->firstWhere('is_default', true) ?? $this->phones->first();
    }

    public function defaultBankAccount(): ?SupplierBankAccount
    {
        return $this->bankAccounts->firstWhere('is_default', true) ?? $this->bankAccounts->first();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupplierDocument::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(SupplierQuote::class);
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class);
    }

    public function credits(): HasMany
    {
        return $this->hasMany(SupplierCredit::class);
    }

    public function connectedGoods(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_supplier', 'supplier_id', 'product_id')
            ->withPivot('is_primary', 'inquiries_enabled', 'supplier_sku', 'last_quoted_price', 'last_quoted_price_dollar', 'last_quoted_at')
            ->withTimestamps();
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
    }

    /**
     * Stable supplier rating (4.2 – 4.9). Falls back to 4.5 when unset.
     */
    public function rating(): float
    {
        return (float) ($this->rating ?? 4.5);
    }
}
