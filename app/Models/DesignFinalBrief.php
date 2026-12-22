<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['design_project_id', 'snapshots', 'notes', 'approved_at', 'assigned_admin_id'])]
class DesignFinalBrief extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $casts = [
        'snapshots' => 'array',
        'approved_at' => JalaliDateTime::class,
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('design');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(DesignProject::class, 'design_project_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
    }
}
