<?php

namespace App\Models;

use App\Traits\HasAuditLog;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Department extends Model
{
    use HasAuditLog, HasFactory;

    protected $table = 'departments';

    protected $fillable = ['name', 'slug', 'description', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Admins grouped into this department (grouping only).
     */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(Admin::class, 'department_admin')->withTimestamps();
    }
}
