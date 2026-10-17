<?php

namespace App\Models;

use App\Enums\LeadStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lead_id', 'title', 'body', 'lead_stage', 'noted_by'])]
class LeadNote extends Model
{
    protected $casts = [
        'lead_stage' => LeadStage::class,
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function noter(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'noted_by');
    }
}
