<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'is_active', 'paused_at'])]
class OperationGroup extends Model
{
    use HasFactory;

    protected $casts = [
        'is_active' => 'boolean',
        'paused_at' => JalaliDateTime::class,
    ];

    public function operations(): HasMany
    {
        return $this->hasMany(Operation::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
