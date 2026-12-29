<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'address', 'is_main', 'is_depot', 'is_active'])]
class Warehouse extends Model
{
    protected $casts = [
        'is_main' => 'boolean',
        'is_depot' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function stock(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(Admin::class, 'warehouse_admin')->withTimestamps();
    }

    public function scopeMain($query)
    {
        return $query->where('is_main', true);
    }

    public function scopeDepot($query)
    {
        return $query->where('is_depot', true);
    }

    public static function main(): ?self
    {
        return static::query()->where('is_main', true)->first();
    }
}
