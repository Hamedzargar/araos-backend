<?php

namespace App\Models;

use App\Support\LeadOptions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'key', 'label', 'is_active', 'sort_order', 'score'])]
class LeadOption extends Model
{
    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'score' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => LeadOptions::flush());
        static::deleted(fn () => LeadOptions::flush());
    }
}
