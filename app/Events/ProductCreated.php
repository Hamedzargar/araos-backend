<?php

namespace App\Events;

use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

class ProductCreated extends AuditableEvent
{
    public function __construct(Product $product, ?Model $actor, array $after = [], array $metadata = [])
    {
        parent::__construct($actor, $product, 'product.created', [], $after, $metadata);
    }
}