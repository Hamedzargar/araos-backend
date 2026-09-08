<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

#[Fillable(['name', 'slug', 'color', 'icon'])]
class BundleBadge extends Model
{
    use HasFactory;

    public function bundles(): MorphToMany
    {
        return $this->morphedByMany(Bundle::class, 'badgeable');
    }
}
