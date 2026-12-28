<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Admin-managed lookup list of predefined rejection reason titles,
 * scoped by domain context (e.g. `supplier`).
 */
#[Fillable(['context', 'title', 'is_active', 'sort_order'])]
class RejectionReason extends Model
{
    use HasAuditLog, SoftDeletes;

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
