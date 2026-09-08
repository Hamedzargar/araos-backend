<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'symbol'])]
class UnitOfMeasure extends Model
{
    use HasFactory;

    public const COUNT_ID = 1;

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
