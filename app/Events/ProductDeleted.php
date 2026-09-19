<?php

namespace App\Events;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

class ProductDeleted extends AuditableEvent
{
    public function __construct(Product $product, ?Model $actor, array $before = [], array $metadata = [])
    {
        parent::__construct($actor, $product, 'product.deleted', $before, [], $metadata);
    }
}