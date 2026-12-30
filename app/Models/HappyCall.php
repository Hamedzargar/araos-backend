<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'customer_id',
    'customer_user_id',
    'organization_unit',
    'crm_specialist_id',
    'assigned_by',
    'assigned_at',
    'available_at',
    'notified_at',
])]
class HappyCall extends Model
{
    protected $casts = [
        'assigned_at' => JalaliDateTime::class,
        'available_at' => JalaliDateTime::class,
        'notified_at' => JalaliDateTime::class,
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerUser(): BelongsTo
    {
        return $this->belongsTo(CustomerUser::class);
    }

    public function crmSpecialist(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'crm_specialist_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_by');
    }
}
