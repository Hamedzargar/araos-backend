<?php

namespace App\Models;

use App\Enums\OrganizationalPosition;
use App\Enums\OrganizationalUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'customer_id',
    'user_id',
    'organizational_unit',
    'organizational_position',
    'is_default',
    'relationship_description',
])]
class CustomerUser extends Model
{
    protected $table = 'customer_user';

    protected $casts = [
        'organizational_unit' => OrganizationalUnit::class,
        'organizational_position' => OrganizationalPosition::class,
        'is_default' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function phones(): HasMany
    {
        return $this->hasMany(CustomerUserPhone::class);
    }
}
