<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'is_active', 'requires_referrer', 'requires_other_name', 'score'])]
class InputSource extends Model
{
    use HasAuditLog;

    protected $casts = [
        'is_active' => 'boolean',
        'requires_referrer' => 'boolean',
        'requires_other_name' => 'boolean',
        'score' => 'integer',
    ];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
