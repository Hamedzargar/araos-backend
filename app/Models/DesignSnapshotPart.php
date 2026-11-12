<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'design_snapshot_id',
    'part',
    'component_id',
    'files',
    'description',
    'approved_at',
    'supplier_approved_at',
    'supplier_rejected_at',
])]
class DesignSnapshotPart extends Model
{
    protected $casts = [
        'files' => 'array',
        'approved_at' => 'datetime',
        'supplier_approved_at' => 'datetime',
        'supplier_rejected_at' => 'datetime',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(DesignSnapshot::class, 'design_snapshot_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(InvoiceItemComponent::class, 'component_id');
    }
}
