<?php

namespace App\Models;

use App\Enums\ShowroomSlotStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['date', 'start_time', 'end_time', 'status'])]
class ShowroomSlot extends Model
{
    protected $casts = [
        'status' => ShowroomSlotStatus::class,
    ];
}
