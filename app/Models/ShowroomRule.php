<?php

namespace App\Models;

use App\Enums\ShowroomRuleBehavior;
use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'title',
    'start_date',
    'end_date',
    'weekday',
    'start_time',
    'end_time',
    'behavior',
    'priority',
    'is_active',
])]
class ShowroomRule extends Model
{
    protected $casts = [
        'weekday' => Weekday::class,
        'behavior' => ShowroomRuleBehavior::class,
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
