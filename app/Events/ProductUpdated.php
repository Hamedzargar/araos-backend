<?php

namespace App\Events;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

class ProductUpdated extends AuditableEvent
{
    public function __construct(Product $product, ?Model $actor, array $before, array $after, array $metadata = [])
    {
        parent::__construct($actor, $product, 'product.updated', $before, $after, $metadata);
    }
}