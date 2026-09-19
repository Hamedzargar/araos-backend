<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'main_areas', 'sub_areas'])]
class SupplierWorkArea extends Model
{
    use HasAuditLog, HasFactory;

    protected $table = 'work_areas';

    protected $casts = [
        'main_areas' => 'array',
        'sub_areas' => 'array',
    ];
}