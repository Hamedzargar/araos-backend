<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'legal_name',
    'email',
    'phone',
    'is_active',
    'address',
    'nature',
    'company_name',
    'registration_number',
    'national_id',
    'economic_code',
    'supplier_name',
    'national_code',
    'head_office_address',
    'warehouse_address',
    'landline',
    'mobile',
    'second_landline',
    'manager_name',
    'manager_mobile',
    'sales_contact_name',
    'sales_contact_mobile',
    'supplier_marketer_id',
    'financial_manager_name',
    'financial_manager_mobile',
    'account_holder',
    'account_number',
    'card_number',
    'sheba_number',
    'vat_status',
    'department_id',
    'created_by',
])]
class Supplier extends Model
{
    use HasAuditLog, HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'address' => 'array',
        ];
    }

    public function workAreas(): BelongsToMany
    {
        return $this->belongsToMany(SupplierWorkArea::class, 'supplier_work_area', 'supplier_id', 'work_area_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(SupplierDocument::class);
    }

    public function connectedGoods(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_supplier', 'supplier_id', 'product_id')
            ->withPivot('is_primary', 'inquiries_enabled', 'supplier_sku', 'last_quoted_price', 'last_quoted_at')
            ->withTimestamps();
    }

    public function marketer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'supplier_marketer_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}