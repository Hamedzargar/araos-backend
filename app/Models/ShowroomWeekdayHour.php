<?php

namespace App\Models;

use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekday', 'is_open', 'start_time', 'end_time'])]
class ShowroomWeekdayHour extends Model
{
    protected $casts = [
        'weekday' => Weekday::class,
        'is_open' => 'boolean',
    ];
}
