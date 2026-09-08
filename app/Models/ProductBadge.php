<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

#[Fillable(['name', 'slug', 'color', 'icon'])]
class ProductBadge extends Model
{
    use HasFactory;

    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'badgeable');
    }
}
