<?php

namespace App\Observers;

use App\Events\ProductCreated;
use App\Events\ProductDeleted;
use App\Events\ProductUpdated;
use App\Models\Product;
use App\Support\AuditContext;

/**
 * Named-event observer for Product (the design's flagship auditable model).
 * Same contract as AuditObserver, but dispatches Product* events.
 */
class ProductObserver
{
    public function created(Product $product): void
    {
        event(new ProductCreated($product, AuditContext::actor(), $product->getAttributes(), AuditContext::metadata()));
    }

    public function updated(Product $product): void
    {
        event(new ProductUpdated(
            $product,
            AuditContext::actor(),
            $product->getOriginal(),
            $product->getAttributes(),
            AuditContext::metadata(),
        ));
    }

    public function deleted(Product $product): void
    {
        event(new ProductDeleted($product, AuditContext::actor(), $product->getAttributes(), AuditContext::metadata()));
    }
}