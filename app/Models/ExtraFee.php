<?php

namespace App\Models;

use App\Enums\ExtraFeeType;
use App\Enums\FeeVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'type', 'value', 'is_active', 'visibility'])]
class ExtraFee extends Model
{
    use HasFactory;

    protected $casts = [
        'type' => ExtraFeeType::class,
        'value' => 'decimal:4',
        'is_active' => 'boolean',
        'visibility' => FeeVisibility::class,
    ];

    public function bundles(): BelongsToMany
    {
        return $this->belongsToMany(Bundle::class, 'bundle_extra_fee')->withTimestamps();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePublic($query)
    {
        return $query->where('visibility', FeeVisibility::Public->value);
    }
}
