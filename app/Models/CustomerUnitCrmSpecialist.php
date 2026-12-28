<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_id', 'organization_unit', 'admin_id', 'assigned_by', 'assigned_at'])]
class CustomerUnitCrmSpecialist extends Model
{
    protected $casts = [
        'assigned_at' => JalaliDateTime::class,
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_by');
    }
}
