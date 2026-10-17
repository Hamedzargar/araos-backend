<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'key', 'is_active'])]
class CrmDataRule extends Model
{
    use HasAuditLog;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Whether the uniqueness rule with the given key is currently enforced.
     */
    public static function isActive(string $key): bool
    {
        return static::query()
            ->where('key', $key)
            ->where('is_active', true)
            ->exists();
    }
}
