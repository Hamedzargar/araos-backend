<?php

namespace App\Models;

use App\Enums\PreferredInteractionType;
use App\Enums\SalesMeetingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'lead_id',
    'expert_id',
    'route',
    'date',
    'time',
    'status',
    'completion_percent',
    'no_show_reason',
    'result',
])]
class SalesMeeting extends Model
{
    protected $casts = [
        'route' => PreferredInteractionType::class,
        'status' => SalesMeetingStatus::class,
        'completion_percent' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'expert_id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->orderByDesc('id');
    }
}
